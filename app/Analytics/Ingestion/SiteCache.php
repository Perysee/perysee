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
use Illuminate\Support\Facades\Log;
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

    /**
     * Only a store that every PHP process reads, so that a change made by one is seen by the others at once. A database
     * cache is left out too: it would cost the queries it is meant to spare. `array` lives for one request only.
     */
    public static function enabled(): bool
    {
        return in_array(config('cache.stores.'.config('cache.default').'.driver'), ['file', 'redis', 'memcached', 'array'], true);
    }

    /** The site of this public identifier; read with a shared lock when it comes from the database. */
    public static function find(string $publicId): ?Website
    {
        $read = fn (): ?Website => Website::where('public_id', $publicId)->sharedLock()->first();
        if (! self::enabled()) {
            return $read();
        }
        $key = 'perysee.site.'.$publicId;
        $cached = Cache::many([self::GENERATION, $key]);
        $generation = $cached[self::GENERATION] ?? null;
        $entry = $cached[$key] ?? null;
        if ($generation === null) {
            // Lost or never written: nothing read under an earlier one is trusted.
            Cache::add(self::GENERATION, Str::random(16));
            $generation = Cache::get(self::GENERATION);
        } elseif (is_array($entry) && ($entry['generation'] ?? null) === $generation) {
            return (new Website)->newFromBuilder($entry['attributes']);
        }
        $site = $read();
        if ($site) {
            $attributes = $site->getAttributes();
            unset($attributes['crawl_key_hash']);
            Cache::put($key, ['generation' => $generation, 'attributes' => $attributes], self::TTL);
        }

        return $site;
    }

    public static function flush(): void
    {
        DB::afterCommit(function (): void {
            try {
                if (Cache::forever(self::GENERATION, Str::random(16))) {
                    return;
                }
            } catch (Throwable) {
                // Reported below.
            }
            // The change is stored; the entries expire on their own.
            Log::warning('The site cache could not be renewed: changes are seen within five minutes.');
        });
    }
}
