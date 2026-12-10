<?php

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

    public function __construct(private readonly OutboundUrl $urls) {}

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
        $resolved = $this->urls->check($url, $allowPrivate);
        $ip = $resolved->ips[0];
        $pin = $resolved->host.':'.$resolved->port.':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip);
        try {
            $response = Http::withHeaders($headers)
                ->withUserAgent('Perysee/'.config('perysee.version'))
                ->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => [$pin]]])
                ->timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(self::TIMEOUT_SECONDS)
                ->withBody($json, 'application/json')
                ->post($resolved->url);
        } catch (ConnectionException) {
            throw new OutboundFailed(null);
        }
        if (! $response->successful()) {
            throw new OutboundFailed($response->status());
        }

        return $response;
    }
}
