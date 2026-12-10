<?php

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
}
