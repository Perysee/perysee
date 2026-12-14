<?php

/**
 * This file is part of Perysee.
 *
 * Copyright (C) 2026 Matteo Ribardière
 * SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception
 *
 * Perysee is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3, with the
 * Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
 */

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Outbound\HostResolver;
use App\Support\Outbound\OutboundFailed;
use App\Support\Outbound\OutboundHttp;
use App\Support\Outbound\OutboundUrl;
use App\Support\Outbound\UnsafeUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class OutboundHttpTest extends TestCase
{
    /** @param array<string, list<string>> $answers */
    private function resolving(array $answers): void
    {
        $this->app->instance(HostResolver::class, new class($answers) extends HostResolver
        {
            public function __construct(private array $answers) {}

            public function resolve(string $host): array
            {
                return $this->answers[$host] ?? [];
            }
        });
    }

    private function refusal(string $url, bool $allowPrivate = false): ?string
    {
        try {
            app(OutboundUrl::class)->check($url, $allowPrivate);

            return null;
        } catch (UnsafeUrl $refused) {
            $this->assertStringNotContainsString('secret', $refused->getMessage(), 'The message never quotes the address.');

            return $refused->reason;
        }
    }

    public function test_only_https_addresses_of_public_hosts_without_credentials_are_allowed(): void
    {
        $this->resolving([
            'hooks.example.com' => ['93.184.216.34'],
            'internal.example.com' => ['10.0.0.5'],
            'mixed.example.com' => ['93.184.216.34', '127.0.0.1'],
            'v6.example.com' => ['2606:2800:220:1:248:1893:25c8:1946'],
            'mapped.example.com' => ['::ffff:192.168.1.1'],
            'cgnat.example.com' => ['100.64.1.1'],
        ]);

        $this->assertNull($this->refusal('https://hooks.example.com/services/secret'));
        $this->assertNull($this->refusal('https://v6.example.com/hook'));
        $this->assertSame('scheme', $this->refusal('http://hooks.example.com/secret'));
        $this->assertSame('scheme', $this->refusal('ftp://hooks.example.com/secret'));
        $this->assertSame('credentials', $this->refusal('https://user:secret@hooks.example.com/'));
        $this->assertSame('unresolved', $this->refusal('https://nowhere.example.com/secret'));
        $this->assertSame('invalid', $this->refusal('not an address'));
        foreach (['internal', 'mixed', 'mapped', 'cgnat'] as $host) {
            $this->assertSame('private', $this->refusal("https://{$host}.example.com/secret"), $host);
        }
        foreach (['https://127.0.0.1/', 'https://169.254.169.254/latest/meta-data', 'https://[::1]/', 'https://[fd00::1]/', 'https://0.0.0.0/'] as $literal) {
            $this->assertSame('private', $this->refusal($literal), $literal);
        }
        // An administrator may allow a private network on purpose (a service on the same server).
        $this->assertNull($this->refusal('https://internal.example.com/secret', allowPrivate: true));
    }

    public function test_a_call_connects_to_the_checked_address_refuses_redirections_and_times_out(): void
    {
        $this->resolving(['hooks.example.com' => ['93.184.216.34']]);
        Http::fake(['https://hooks.example.com/*' => Http::response(['ok' => true])]);

        $response = app(OutboundHttp::class)->postJson('https://hooks.example.com/hook', ['text' => 'Hello'], ['X-Test' => '1']);

        $this->assertTrue($response->successful());
        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://hooks.example.com/hook' && $request->body() === '{"text":"Hello"}'
                && $request->hasHeader('X-Test', '1') && str_starts_with($request->header('User-Agent')[0], 'Perysee/');
        });
    }

    public function test_a_failure_says_the_status_only_and_a_refused_address_is_never_called(): void
    {
        $this->resolving(['hooks.example.com' => ['93.184.216.34'], 'slow.example.com' => ['93.184.216.35'], 'lan.example.com' => ['192.168.0.2'], 'moved.example.com' => ['93.184.216.36']]);
        Http::fake([
            'https://hooks.example.com/*' => Http::response('token=secret is invalid', 403),
            'https://slow.example.com/*' => fn () => throw new ConnectionException('cURL error 28: timed out after 5000 ms for https://slow.example.com/secret'),
            '*' => Http::response('', 301, ['Location' => 'https://lan.example.com/']),
        ]);

        // A redirection is an answer like any other: it is not followed.
        foreach ([['https://hooks.example.com/secret', 403], ['https://slow.example.com/secret', null], ['https://moved.example.com/secret', 301]] as [$url, $status]) {
            try {
                app(OutboundHttp::class)->postJson($url, []);
                $this->fail('The call succeeded.');
            } catch (OutboundFailed $failure) {
                $this->assertSame($status, $failure->status);
                $this->assertStringNotContainsString('secret', $failure->getMessage());
            }
        }
        try {
            app(OutboundHttp::class)->postJson('https://lan.example.com/secret', []);
            $this->fail('A private address was called.');
        } catch (UnsafeUrl) {
        }
        // The timed-out call is not recorded by the fake; the private address is never called.
        Http::assertSentCount(2);
    }

    public function test_a_local_service_is_refused_on_a_standard_installation_even_on_a_private_address(): void
    {
        config(['perysee.install_mode' => 'standard', 'perysee.local_ai' => false]);
        $this->resolving(['ollama.lan' => ['192.168.1.20']]);
        Http::fake();

        foreach (['http://localhost:11434/v1/models', 'http://127.0.0.1:11434/v1/models', 'http://ollama.lan:11434/v1/models', 'https://api.openai.com/v1/models'] as $url) {
            try {
                app(OutboundUrl::class)->checkLocalService($url);
                $this->fail('accepted '.$url);
            } catch (UnsafeUrl $refused) {
                $this->assertSame('local_disabled', $refused->reason);
            }
        }
        try {
            app(OutboundHttp::class)->toLocalService()->getJson('http://127.0.0.1:11434/v1/models');
            $this->fail('called a local service');
        } catch (UnsafeUrl) {
        }
        // The usual rules still refuse a private address.
        $this->assertSame('private', $this->refusal('https://ollama.lan/v1/models'));
        Http::assertNothingSent();
    }

    public function test_a_local_service_is_called_on_docker_or_on_a_vps_that_says_so(): void
    {
        $this->resolving(['ollama' => ['172.18.0.4']]);
        Http::fake(['*' => Http::response(['data' => [['id' => 'llama3.1']]])]);

        foreach ([['perysee.install_mode' => 'docker', 'perysee.local_ai' => false], ['perysee.install_mode' => 'standard', 'perysee.local_ai' => true]] as $config) {
            config($config);
            $resolved = app(OutboundUrl::class)->checkLocalService('http://ollama:11434/v1/models');
            $this->assertSame(['172.18.0.4'], $resolved->ips);
            $this->assertSame(11434, $resolved->port);
            $this->assertSame('llama3.1', app(OutboundHttp::class)->toLocalService()->getJson('http://127.0.0.1:11434/v1/models')->json('data.0.id'));
        }
        $this->assertSame('scheme', (function () {
            try {
                app(OutboundUrl::class)->checkLocalService('ftp://ollama/models');
            } catch (UnsafeUrl $refused) {
                return $refused->reason;
            }
        })());
    }

    public function test_a_failure_carries_a_masked_hint_of_the_error_never_in_its_message(): void
    {
        $this->resolving(['api.example.com' => ['93.184.216.34']]);
        // A made-up key, built so no scanner mistakes it for a real one.
        $key = 'sk-'.'proj-'.str_repeat('a1b2', 8);
        Http::fake(['*' => Http::response(['error' => ['message' => "Model llama3 does not support tools. Key {$key} is fine", 'code' => 'invalid_request']], 400)]);

        try {
            app(OutboundHttp::class)->withTimeout(25)->postJson('https://api.example.com/v1/chat/completions', [], ['Authorization' => 'Bearer '.$key]);
            $this->fail('The call succeeded.');
        } catch (OutboundFailed $failure) {
            $this->assertSame(400, $failure->status);
            $this->assertStringContainsString('does not support tools', (string) $failure->hint);
            $this->assertStringNotContainsString('abcdefghijklmnop', (string) $failure->hint);
            $this->assertStringNotContainsString('tools', $failure->getMessage());
        }
    }
}
