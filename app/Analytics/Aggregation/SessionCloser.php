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

namespace App\Analytics\Aggregation;

use App\Analytics\Continuity\ContinuityLog;
use App\Analytics\Reporting\ReportCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Closes the sessions idle for {@see self::IDLE_MINUTES} (sessions mode): the last page becomes the exit page and an
 * engaged session (at least two pageviews, a named event or a conversion) is counted, both in the local day and hour
 * the session started, so that they add up with the sessions of that bucket. closed_at is written in the same
 * transaction, so a session is never counted twice; a pageview after the idle delay opens a new session (Aggregator).
 *
 * The caller holds the aggregation lock: no event of these sessions can be aggregated meanwhile.
 */
final class SessionCloser
{
    /** The idle delay after which a session ends, as the tracker's cookie does. */
    public const IDLE_MINUTES = 30;

    /** A page that was not found says nothing of the interest of the visit. */
    /** What a page reports about itself: nothing the visitor did. */
    public const NOT_ENGAGING_EVENTS = ['not_found', 'js_error'];

    public const MIN_ENGAGED_PAGEVIEWS = 2;

    public function __construct(private readonly ContinuityLog $continuity) {}

    /** Whether a session may be due, the only read of an idle pass (index closed_at, last_seen_at). */
    public function due(Carbon $now): bool
    {
        return DB::table('measured_sessions')->whereNull('closed_at')->where('last_seen_at', '<', $this->format($now->copy()->subMinutes(self::IDLE_MINUTES)))->exists();
    }

    /**
     * Closes at most $limit sessions per batch and $batches batches.
     *
     * @return int Sessions closed.
     */
    public function close(Carbon $now, int $limit, int $batches): int
    {
        // An event still waiting for aggregation may continue a session: nothing idle since before it is closed. The
        // first pending id is the oldest received (ids follow reception), one row read through idx_pending.
        $oldest = DB::table('events')->whereNull('processed_at')->orderBy('id')->value('received_at');
        $until = $oldest !== null && Carbon::parse($oldest, 'UTC')->lt($now) ? Carbon::parse($oldest, 'UTC') : $now->copy();
        $cutoff = $this->format($until->subMinutes(self::IDLE_MINUTES));
        $closed = 0;
        for ($batch = 0; $batch < $batches; $batch++) {
            $rows = DB::table('measured_sessions')->whereNull('closed_at')->where('last_seen_at', '<', $cutoff)->orderBy('last_seen_at')->limit($limit)->get();
            if ($rows->isEmpty()) {
                break;
            }
            DB::transaction(fn () => $this->closeBatch($rows, $now));
            $closed += $rows->count();
            if ($rows->count() < $limit) {
                break;
            }
        }

        return $closed;
    }

    /** @param  Collection<int, object>  $rows */
    private function closeBatch($rows, Carbon $now): void
    {
        $sites = DB::table('websites')->whereIn('id', $rows->pluck('website_id')->unique())->get(['id', 'timezone', 'deleting_at'])->keyBy('id');
        // Engaged sessions change in the statistics of these sites.
        app(ReportCache::class)->bump($sites->keys());
        $conversions = [];
        foreach ($rows->groupBy('website_id') as $site => $sessions) {
            foreach ($sessions->pluck('session_key')->chunk(500) as $keys) {
                foreach (DB::table('goal_sessions')->where('website_id', $site)->whereIn('session_key', $keys->values())->whereNotNull('converted_at')->get(['session_key', 'converted_at']) as $conversion) {
                    $slot = $site.'|'.$conversion->session_key;
                    $conversions[$slot] = max($conversions[$slot] ?? '', (string) $conversion->converted_at);
                }
            }
        }
        $dimensions = new DimensionCounters;
        $daily = $hourly = $starts = [];
        foreach ($rows as $row) {
            $site = $sites->get($row->website_id);
            // Sessions of a site being deleted, and those open before the entry was measured, end without figures.
            if (! $site || $site->deleting_at || $row->entry_path === null) {
                continue;
            }
            $local = Carbon::parse($row->first_seen_at, 'UTC')->setTimezone($site->timezone);
            $date = $local->toDateString();
            $hour = $local->copy()->startOfHour()->utc()->toDateTimeString();
            $dimensions->add($site->id, $date, 'exit_path', (string) ($row->last_path ?? $row->entry_path));
            $converted = ($conversions[$site->id.'|'.$row->session_key] ?? '') >= (string) $row->first_seen_at;
            $engaged = (int) $row->pageviews >= self::MIN_ENGAGED_PAGEVIEWS || (int) $row->named_events > 0 || $converted;
            // The bounce rate is read from these: sessions that ended, and those among them that did nothing more.
            foreach (['entry' => (string) $row->entry_path, 'source' => $row->entry_source] as $kind => $value) {
                if ($value !== null) {
                    $dimensions->add($site->id, $date, 'closed_'.$kind, (string) $value);
                    if (! $engaged) {
                        $dimensions->add($site->id, $date, 'bounce_'.$kind, (string) $value);
                    }
                }
            }
            if ($engaged) {
                $daily[$site->id][$date] = ($daily[$site->id][$date] ?? 0) + 1;
                $hourly[$site->id][$hour] = ($hourly[$site->id][$hour] ?? 0) + 1;
            }
            $starts[$site->id] = min($starts[$site->id] ?? $date, $date);
        }
        $dimensions->flush();
        foreach (['stats_daily' => [$daily, 'stat_date'], 'stats_hourly' => [$hourly, 'bucket_start']] as $table => [$counts, $column]) {
            foreach ($counts as $site => $buckets) {
                foreach ($buckets as $bucket => $count) {
                    // The row exists: the session was counted there. If retention removed it, there is nothing to add to.
                    DB::table($table)->where('website_id', $site)->where($column, $bucket)->increment('engaged_sessions', $count);
                }
            }
        }
        $this->noteStarts($starts);
        foreach ($rows->groupBy('website_id') as $site => $sessions) {
            foreach ($sessions->pluck('session_key')->chunk(500) as $keys) {
                DB::table('measured_sessions')->where('website_id', $site)->whereIn('session_key', $keys->values())->whereNull('closed_at')->update(['closed_at' => $this->format($now)]);
            }
        }
    }

    /**
     * The continuity log dates the start of entry, exit and engagement figures once per site: they are not
     * recomputed for earlier days.
     *
     * @param  array<int, string>  $starts  First local day closed, by site.
     */
    private function noteStarts(array $starts): void
    {
        if ($starts === []) {
            return;
        }
        $noted = DB::table('continuity_log')->where('kind', 'measurement_start')->whereIn('website_id', array_keys($starts))->pluck('website_id')->map(fn ($id) => (int) $id)->all();
        foreach (array_diff_key($starts, array_flip($noted)) as $site => $date) {
            $this->continuity->record('measurement_start', (int) $site, ContinuityLog::NOTE, 'sessions', ['measures' => 'entry_exit_engaged'], $date);
        }
    }

    private function format(Carbon $time): string
    {
        return $time->copy()->utc()->format('Y-m-d H:i:s.v');
    }
}
