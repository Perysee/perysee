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

use App\Analytics\Aggregation\UpsertIncrement;
use App\Analytics\InstanceHealth;
use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Daily visitors (ADR 022), without cookie: the address and the browser are hashed with a random salt of the day, and
 * only whether this site has already seen that hash today is kept. The salt and the hashes of a day are destroyed
 * once it is over, so nothing links a visitor from one day, or one site, to another.
 */
class VisitorCounter
{
    /** The last day destroyed up to, so that the hourly pass asks the database once a day. */
    private const PURGED = 'perysee.visitor-purged-before';

    public function __construct(private readonly InstanceHealth $health) {}

    /**
     * Counts the visitor on each day, in the time zone of the site, of the views just stored: a view sent late belongs
     * to the day it happened.
     *
     * @param  string  ...$received  the reception times (UTC) of those views
     */
    public function record(Website $site, string $address, string $agent, string ...$received): void
    {
        if (BotFilter::isBot($agent)) {
            return;
        }
        $dates = array_unique(array_map(fn (string $at): string => Carbon::parse($at, 'UTC')->setTimezone($site->timezone)->toDateString(), $received));
        foreach ($dates as $date) {
            $this->count($site, $address, $agent, $date);
        }
    }

    private function count(Website $site, string $address, string $agent, string $date): void
    {
        $seen = ['website_id' => $site->id, 'stat_date' => $date, 'visitor_hash' => hash_hmac('sha256', $site->id.'|'.$address.'|'.substr($agent, 0, 512), $this->salt($date))];
        if (DB::table('visitor_seen')->insertOrIgnore($seen) === 0) {
            return;
        }
        $day = ['website_id' => $site->id, 'stat_date' => $date];
        if (! DB::table('stats_visitor_daily')->where($day)->exists()) {
            $cutoff = now('UTC')->subDays($this->health->retentionDays('stats_retention_days') + 1)->toDateString();
            DB::table('stats_visitor_daily')->where('website_id', $site->id)->where('stat_date', '<', $cutoff)->delete();
        }
        DB::table('stats_visitor_daily')->upsert([$day + ['visitors' => 1]], ['website_id', 'stat_date'], UpsertIncrement::columns(['visitors']));
    }

    /** Destroys the salts and hashes of the days that are over everywhere. */
    public static function forgetClosedDays(): void
    {
        // Yesterday in UTC is still today or yesterday in every time zone.
        $before = now('UTC')->subDay()->toDateString();
        DB::table('visitor_seen')->where('stat_date', '<', $before)->delete();
        DB::table('visitor_salts')->where('stat_date', '<', $before)->delete();
    }

    /**
     * The scheduled pass (hourly, CoreTasks): destroys once a day what is over, so that no hit has to.
     */
    public static function forgetWhenIdle(): void
    {
        $before = now('UTC')->subDay()->toDateString();
        if (Cache::get(self::PURGED) !== $before) {
            self::forgetClosedDays();
            Cache::forever(self::PURGED, $before);
        }
    }

    private function salt(string $date): string
    {
        $key = 'perysee.visitor-salt.'.$date;
        if (SiteCache::enabled() && is_string($salt = Cache::get($key)) && $salt !== '') {
            return $salt;
        }
        $query = fn () => DB::table('visitor_salts')->where('stat_date', $date);
        $salt = $query()->value('salt');
        if (! $salt) {
            DB::table('visitor_salts')->insertOrIgnore(['stat_date' => $date, 'salt' => bin2hex(random_bytes(32))]);
            // A locking read: under REPEATABLE READ a plain one keeps the snapshot of the first, and does not see the
            // salt another request committed in between, which is the one the insert just gave way to.
            $salt = $query()->sharedLock()->value('salt');
        }
        if (! $salt) {
            // Never hash with an empty key: the hit fails and the tracker sends it again.
            throw new RuntimeException('The visitor salt of the day cannot be read.');
        }
        if (SiteCache::enabled()) {
            // Kept no longer than the salt itself: the day is over everywhere two days after it began in UTC.
            DB::afterCommit(fn () => Cache::put($key, $salt, Carbon::parse($date, 'UTC')->addDays(2)));
        }

        return $salt;
    }
}
