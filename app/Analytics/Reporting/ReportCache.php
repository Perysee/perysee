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

namespace App\Analytics\Reporting;

use App\Models\Website;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * A short read cache for the reports that cost the most (series, breakdowns, comparisons, goals): the same figures are
 * asked by the interface, the assistant, the multi-site views, the alerts and the scheduled reports, and they change
 * only when an aggregation pass writes the statistics of the site.
 *
 * - The key holds the site, a version of its statistics, whether events of the site still wait, the locale, the method
 *   and its arguments (period, filters, dimension, value). The version is a random token replaced after every write of
 *   the statistics of the site ({@see bump()}, after the commit): an entry of an older version is never read again and
 *   expires on its own, so nothing is ever deleted, and a cleared cache never brings an old entry back.
 * - Whether events wait is read live (one indexed read per site and request): an entry holds the `pending` flag it
 *   was computed with, and the comparison verdicts depend on it.
 * - At most {@see TTL} seconds, and nothing over {@see MAX_ROWS} rows. Nothing for a public share link, so that a
 *   widely shared link cannot fill the cache.
 *
 * Within an HTTP request, the versions and waiting flags read are remembered until it ends, and a bump of this process
 * forgets them for its site. A console process (the scheduler, a module task) reads them every time: it lives across
 * the aggregations of other processes, and a report it sends must not rest on a verdict read before them.
 */
final class ReportCache
{
    public const TTL = 900;

    public const MAX_ROWS = 100;

    /** @var array<int, string> */
    private array $versions = [];

    /** @var array<int, bool> */
    private array $pending = [];

    /** The version that every site shares, changed by a change of the whole instance (a retention setting). */
    private ?string $global = null;

    /**
     * The cached result of `$method` with `$arguments`, or `$compute()` kept for the next reads.
     *
     * @template T
     *
     * @param  list<mixed>  $arguments  what the result depends on besides the site: periods, filters, dimension, flags
     * @param  Closure(): T  $compute
     * @return T
     */
    public function remember(Website $site, string $method, array $arguments, Closure $compute): mixed
    {
        if (! $this->enabled()) {
            return $compute();
        }
        [$found, $value] = $this->lookup($site, $method, $arguments);
        if ($found) {
            return $value;
        }
        $value = $compute();
        $this->store($site, $method, $arguments, $value);

        return $value;
    }

    /**
     * The entry of `$method` with `$arguments`, for a caller that computes the missing ones together.
     *
     * @param  list<mixed>  $arguments
     * @return array{0: bool, 1: mixed} whether it was found, and its value
     */
    public function lookup(Website $site, string $method, array $arguments): array
    {
        if (! $this->enabled()) {
            return [false, null];
        }
        try {
            $cached = Cache::get($this->key($site, $method, $arguments));
        } catch (Throwable) {
            $cached = null;
        }

        return is_array($cached) && array_key_exists('value', $cached) ? [true, $cached['value']] : [false, null];
    }

    /** Keeps a value computed by the caller, unless it is too long or the cache is off for this request. */
    public function store(Website $site, string $method, array $arguments, mixed $value): void
    {
        if (! $this->enabled() || $this->rows($value) > self::MAX_ROWS) {
            return;
        }
        try {
            Cache::put($this->key($site, $method, $arguments), ['value' => $value], (int) config('perysee.report_cache.ttl', self::TTL));
        } catch (Throwable) {
            // A cache that cannot be written leaves the report as it was computed.
        }
    }

    private function key(Website $site, string $method, array $arguments): string
    {
        return 'reports:'.$site->id.':'.$this->version($site->id).':'.($this->pending($site->id) ? 'p' : 'c').':'
            .hash('xxh128', json_encode([app()->getLocale(), $site->timezone, $site->tracking_mode, $method, $this->normalise($arguments)], JSON_THROW_ON_ERROR));
    }

    /** The version of the statistics of a site, with the one of the instance; a site that has none yet gets one. */
    public function version(int $siteId): string
    {
        if (! $this->withinRequest()) {
            return $this->read('reports:v:'.$siteId).$this->read('reports:v:all');
        }

        return $this->token($siteId).($this->global ??= $this->read('reports:v:all'));
    }

    private function token(int $siteId): string
    {
        return $this->versions[$siteId] ??= $this->read('reports:v:'.$siteId);
    }

    private function read(string $key): string
    {
        try {
            $version = Cache::get($key);
            if (! is_string($version)) {
                $version = Str::random(12);
                Cache::forever($key, $version);
            }

            return $version;
        } catch (Throwable) {
            return Str::random(12);
        }
    }

    /** Gives every site a new version, after the commit. */
    public function bumpAll(): void
    {
        DB::afterCommit(function (): void {
            try {
                Cache::forever('reports:v:all', Str::random(12));
            } catch (Throwable) {
                // At worst the entries stay until they expire.
            }
            $this->global = null;
            $this->pending = [];
        });
    }

    /**
     * Gives the statistics of these sites a new version, once the transaction that wrote them is committed (at once
     * outside a transaction): a reader that took the new version before the commit would keep old figures under it.
     *
     * @param  iterable<int>|int  $siteIds
     */
    public function bump(iterable|int $siteIds): void
    {
        $ids = array_values(array_unique(array_map('intval', is_int($siteIds) ? [$siteIds] : [...$siteIds])));
        if ($ids === []) {
            return;
        }
        DB::afterCommit(function () use ($ids): void {
            foreach ($ids as $id) {
                try {
                    Cache::forever('reports:v:'.$id, Str::random(12));
                } catch (Throwable) {
                    // At worst the entries of this site stay until they expire.
                }
                unset($this->versions[$id], $this->pending[$id]);
            }
        });
    }

    /**
     * Tells what a caller already read about the events waiting, so that the cache does not read it again.
     *
     * @param  array<int, bool>  $pending  by site id
     */
    public function knowPending(array $pending): void
    {
        $this->pending = $pending + $this->pending;
    }

    /** Whether events of the site still wait for the aggregation, read once per request. */
    public function pending(int $siteId): bool
    {
        if (! $this->withinRequest()) {
            return DB::table('events')->where('website_id', $siteId)->whereNull('processed_at')->exists();
        }

        return $this->pending[$siteId] ??= DB::table('events')->where('website_id', $siteId)->whereNull('processed_at')->exists();
    }

    /** Whether this runs for a routed HTTP request, the span the remembered values are valid for. */
    private function withinRequest(): bool
    {
        return request()->route() !== null;
    }

    private function enabled(): bool
    {
        return (bool) config('perysee.report_cache.enabled', true) && ! request()->attributes->has('share_link');
    }

    /** The arguments as plain, ordered values: the UTC bounds of a period are left out, its local days say the same. */
    private function normalise(mixed $value): mixed
    {
        if ($value instanceof CarbonInterface) {
            return $value->toIso8601String();
        }
        if (! is_array($value)) {
            return is_object($value) ? (array) $value : $value;
        }
        if (! array_is_list($value)) {
            unset($value['start'], $value['end']);
            ksort($value);
        }

        return array_map(fn (mixed $item): mixed => $this->normalise($item), $value);
    }

    /** The longest list of the result, its own or one of its values, two levels down. */
    private function rows(mixed $value, int $depth = 0): int
    {
        if (! is_array($value)) {
            return 0;
        }
        $rows = array_is_list($value) ? count($value) : 0;
        if ($depth < 2) {
            foreach ($value as $item) {
                $rows = max($rows, $this->rows($item, $depth + 1));
            }
        }

        return $rows;
    }
}
