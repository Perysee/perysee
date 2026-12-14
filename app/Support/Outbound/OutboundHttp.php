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

namespace App\Support\Outbound;

use App\Modules\ModuleApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Calls an address checked by {@see OutboundUrl}: the connection goes to the IP address that was checked (cURL
 * `CURLOPT_RESOLVE`), redirections are refused, and the request gives up after five seconds. A failure raises
 * {@see OutboundFailed}, whose message never quotes the address nor the answer.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::OUTBOUND_SINCE}.
 */
final class OutboundHttp
{
    public const TIMEOUT_SECONDS = 5;

    /** The longest a caller may wait for an answer (a language model): a request must end within PHP's time limit. */
    public const MAX_TIMEOUT_SECONDS = 30;

    private bool $local = false;

    private int $timeout = self::TIMEOUT_SECONDS;

    public function __construct(private readonly OutboundUrl $urls) {}

    /**
     * The same client for a service on the instance's own network (OutboundUrl::checkLocalService): http allowed and
     * private addresses accepted, only on an instance where LocalNetwork::allowed(); refused everywhere else.
     *
     * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ASSISTANT_API_SINCE}.
     */
    public function toLocalService(): self
    {
        $local = clone $this;
        $local->local = true;

        return $local;
    }

    /**
     * The same client waiting up to `$seconds` for an answer (at most MAX_TIMEOUT_SECONDS), for a service that thinks
     * before it answers. The connection itself still gives up after TIMEOUT_SECONDS.
     *
     * @api Part of module API 1, see {@see self::toLocalService()}.
     */
    public function withTimeout(int $seconds): self
    {
        $client = clone $this;
        $client->timeout = max(1, min($seconds, self::MAX_TIMEOUT_SECONDS));

        return $client;
    }

    /**
     * Reads a JSON answer with GET (a list of models), under the same rules as a POST.
     *
     * @api Part of module API 1, see {@see self::toLocalService()}.
     *
     * @param  array<string, string>  $headers
     *
     * @throws UnsafeUrl
     * @throws OutboundFailed
     */
    public function getJson(string $url, array $headers = []): Response
    {
        return $this->call('GET', $url, null, $headers, false);
    }

    /**
     * Sends a JSON body and returns the answer when its status is 2xx.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     *
     * @throws UnsafeUrl when the address is refused
     * @throws OutboundFailed when the call fails or the status is not 2xx
     */
    public function postJson(string $url, array $body, array $headers = [], bool $allowPrivate = false): Response
    {
        return $this->send($url, json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $headers, $allowPrivate);
    }

    /**
     * Sends a raw JSON string, for a caller that signs the exact bytes.
     *
     * @param  array<string, string>  $headers
     *
     * @throws UnsafeUrl
     * @throws OutboundFailed
     */
    public function send(string $url, string $json, array $headers = [], bool $allowPrivate = false): Response
    {
        return $this->call('POST', $url, $json, $headers, $allowPrivate);
    }

    /** @param array<string, string> $headers */
    private function call(string $method, string $url, ?string $json, array $headers, bool $allowPrivate): Response
    {
        $resolved = $this->local ? $this->urls->checkLocalService($url) : $this->urls->check($url, $allowPrivate);
        $ip = $resolved->ips[0];
        $pin = $resolved->host.':'.$resolved->port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip);
        $timeout = $this->timeout;
        try {
            $request = Http::withHeaders($headers)
                ->withUserAgent('Perysee/'.config('perysee.version'))
                ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => [$pin]]])
                ->timeout($timeout)
                ->connectTimeout(min($timeout, self::TIMEOUT_SECONDS));
            $response = $method === 'GET'
                ? $request->acceptJson()->get($resolved->url)
                : $request->withBody((string) $json, 'application/json')->post($resolved->url);
        } catch (ConnectionException) {
            throw new OutboundFailed(null);
        }
        if (! $response->successful()) {
            throw new OutboundFailed($response->status(), OutboundFailed::hintOf($response->body()));
        }

        return $response;
    }
}
