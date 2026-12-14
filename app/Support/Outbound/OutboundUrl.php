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

/**
 * Checks an address before the instance calls it on behalf of an administrator or a module (webhooks, chat
 * services): https only, no credentials in the address, and every address the host resolves to must be public.
 * The resolved address is returned so that the request connects to it and nothing else (no DNS rebinding between the
 * check and the call); {@see OutboundHttp} does that and refuses redirections.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::OUTBOUND_SINCE}.
 */
final class OutboundUrl
{
    /** Ranges PHP's FILTER_FLAG_NO_PRIV_RANGE and FILTER_FLAG_NO_RES_RANGE let through but that are not the public internet. */
    private const EXTRA_BLOCKED = [
        '0.0.0.0/8', '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '255.255.255.255/32',
        '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32', '2002::/16', 'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    public function __construct(private readonly HostResolver $resolver) {}

    /** @throws UnsafeUrl */
    public function check(string $url, bool $allowPrivate = false): ResolvedUrl
    {
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['host']) || preg_match('/[\s\x00-\x1F\x7F]/', $url)) {
            throw new UnsafeUrl('invalid');
        }
        if (strtolower($parts['scheme'] ?? '') !== 'https') {
            throw new UnsafeUrl('scheme');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrl('credentials');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        $port = (int) ($parts['port'] ?? 443);
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolver->resolve($host);
        if ($ips === []) {
            throw new UnsafeUrl('unresolved');
        }
        if (! $allowPrivate) {
            foreach ($ips as $ip) {
                if (! self::isPublic($ip)) {
                    throw new UnsafeUrl('private');
                }
            }
        }

        return new ResolvedUrl($url, $host, $port, $ips);
    }

    /**
     * Checks the address of a service on the instance's own network (a local language model): http or https, no
     * credentials, a host that resolves, on a private, local or public address. Refused outright with the reason
     * `local_disabled` unless {@see LocalNetwork::allowed()}: never on shared hosting.
     *
     * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ASSISTANT_API_SINCE}.
     *
     * @throws UnsafeUrl
     */
    public function checkLocalService(string $url): ResolvedUrl
    {
        if (! LocalNetwork::allowed()) {
            throw new UnsafeUrl('local_disabled');
        }
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['host']) || preg_match('/[\s\x00-\x1F\x7F]/', $url)) {
            throw new UnsafeUrl('invalid');
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeUrl('scheme');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrl('credentials');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolver->resolve($host);
        if ($ips === []) {
            throw new UnsafeUrl('unresolved');
        }

        return new ResolvedUrl($url, $host, (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)), $ips);
    }

    public static function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        // An IPv4 address written as IPv6 (::ffff:10.0.0.1) is judged as the IPv4 address.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $mapped)) {
            $ip = $mapped[1];
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        foreach (self::EXTRA_BLOCKED as $range) {
            if (self::inRange($ip, $range)) {
                return false;
            }
        }

        return true;
    }

    private static function inRange(string $ip, string $range): bool
    {
        [$subnet, $bits] = explode('/', $range);
        $address = inet_pton($ip);
        $network = inet_pton($subnet);
        if ($address === false || $network === false || strlen($address) !== strlen($network)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($address, 0, $bytes) !== substr($network, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($address[$bytes]) & $mask) === (ord($network[$bytes]) & $mask);
    }
}
