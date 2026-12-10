<?php

declare(strict_types=1);

namespace App\Support\Outbound;

use App\Modules\ModuleApi;

/**
 * An address that passed {@see OutboundUrl::check()}, with the IP addresses the request must connect to.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::OUTBOUND_SINCE}.
 */
final readonly class ResolvedUrl
{
    /** @param list<string> $ips */
    public function __construct(public string $url, public string $host, public int $port, public array $ips) {}
}
