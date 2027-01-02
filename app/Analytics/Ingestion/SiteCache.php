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

namespace App\Analytics\Ingestion;

use App\Models\Website;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * The site row of the collector, kept in the cache so that a hit does not read it again. Every entry carries the
 * generation it was read under: flush() starts a new one after the commit of a change, so the next hit reads the site
 * again, and an entry written by a request that raced the change is never used. A write that goes around the model
 * (restore, direct SQL) is seen after TTL seconds at the latest.
 */
final class SiteCache
{
    private const GENERATION = 'perysee.sites.generation';

    private const TTL = 300;

    /** A cache kept in the database would cost the queries it is meant to spare. */
    public static function enabled(): bool
    {
        return config('cache.stores.'.config('cache.default').'.driver') !== 'database';
    }

    /**
     * The site of this public identifier (locked for the transaction when it is read from the database) and the
     * generation to give back to unchanged().
     *
     * @return array{0: ?Website, 1: ?string}
     */
    public static function find(string $publicId): array
    {
        $read = fn (): ?Website => Website::where('public_id', $publicId)->sharedLock()->first();
        if (! self::enabled()) {
            return [$read(), null];
        }
        $key = 'perysee.site.'.$publicId;
        $cached = Cache::many([self::GENERATION, $key]);
        $generation = (string) ($cached[self::GENERATION] ?? '');
        $entry = $cached[$key] ?? null;
        if (is_array($entry) && ($entry['generation'] ?? null) === $generation) {
            return [(new Website)->newFromBuilder($entry['attributes']), $generation];
        }
        $site = $read();
        if ($site) {
            $attributes = $site->getAttributes();
            unset($attributes['crawl_key_hash']);
            Cache::put($key, ['generation' => $generation, 'attributes' => $attributes], self::TTL);
        }

        return [$site, $generation];
    }

    /** Whether no site changed since find() answered with this generation. */
    public static function unchanged(?string $generation): bool
    {
        return $generation === null || (string) Cache::get(self::GENERATION, '') === $generation;
    }

    public static function flush(): void
    {
        DB::afterCommit(function (): void {
            try {
                Cache::forever(self::GENERATION, Str::random(16));
            } catch (Throwable) {
                // The change is stored; the entries expire on their own.
            }
        });
    }
}
