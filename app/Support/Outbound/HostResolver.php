<?php

declare(strict_types=1);

namespace App\Support\Outbound;

/** Turns a host name into its IP addresses. A seam for tests: the default asks the system resolver. */
class HostResolver
{
    /** @return list<string> IPv4 and IPv6 addresses, possibly empty. */
    public function resolve(string $host): array
    {
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA); // A failed lookup is an empty answer, reported by the caller.
        foreach (is_array($records) ? $records : [] as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($ip)) {
                $ips[] = $ip;
            }
        }
        if ($ips === []) {
            $ips = gethostbynamel($host) ?: [];
        }

        return array_values(array_unique($ips));
    }
}
