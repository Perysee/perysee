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

namespace App\Analytics\Maintenance;

use App\Analytics\Aggregation\Quarantine;
use App\Analytics\Aggregation\Segments;
use App\Analytics\Continuity\ContinuityLog;
use App\Analytics\Reporting\ReportCache;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What is deleted once data is older than a cutoff, in one place: the scheduled commands and the operator's
 * `perysee:purge` use the same rules, so a manual purge can never delete what the hourly ones would refuse to.
 *
 * Every target works in bounded batches (one SELECT of keys, one delete per batch of keys) and never deletes an
 * event that has not been consolidated. The aggregates, the session registries and the segment counters are also
 * kept while an unprocessed event older than the cutoff exists: its consolidation can still move counters of those
 * historical days and needs the registries to recount a session (Segments::ingest, Aggregator).
 *
 * The caller holds the aggregation lock ({@see AggregationLock}).
 */
final class RetentionPurge
{
    /** The tables of each target, in the order they are emptied. */
    public const TARGETS = [
        'events' => ['events', 'goal_sessions'],
        'stats' => ['stats_daily', 'stats_hourly', 'stats_dimension_daily', 'stats_goal_daily', 'pixel_daily', 'stats_vital_daily', 'stats_reading_daily', 'stats_crawler_daily', 'stats_visitor_daily'],
        'segments' => ['stats_segment_daily', 'stats_segment_hourly'],
        'sessions' => ['measured_sessions', 'segment_sessions'],
        'share-links' => ['share_links'],
    ];

    /**
     * The scope of the note an automatic purge leaves in the continuity log, one per kind of data (the log keeps one
     * note per scope and cutoff day, so the scopes differ). It is a note: the normal expiry is no change of setting.
     */
    public const EXPIRY_SCOPES = ['events' => 'events', 'stats' => 'all', 'segments' => 'segments', 'sessions' => 'sessions'];

    /** The hourly aggregates, which the storage tiers can keep for less time than the daily ones (ADR 011). */
    public const HOURLY = ['stats_hourly', 'stats_segment_hourly'];

    /** The tables that follow the pending events guard: the aggregates and registries a late event can still move. */
    private const GUARDED = ['stats_daily', 'stats_hourly', 'stats_dimension_daily', 'stats_goal_daily', 'stats_segment_daily', 'stats_segment_hourly', 'measured_sessions', 'segment_sessions'];

    /** The column rows are taken by, oldest first: indexed, so that a batch never scans the table. */
    private const AGE = [
        'events' => 'received_at', 'goal_sessions' => 'last_hit_at', 'measured_sessions' => 'last_seen_at',
        'segment_sessions' => 'first_seen_at', 'share_links' => 'id',
    ];

    /**
     * Whether a cutoff has anything to delete, in one read.
     *
     * @param  string|list<string>  $target
     */
    public function pending(string|array $target, Carbon $cutoff): bool
    {
        return $this->due(self::tables($target), $cutoff) !== [];
    }

    /**
     * The tables that have at least one row older than the cutoff, in one read.
     *
     * @param  list<string>  $tables
     * @return list<string> In the order given.
     */
    private function due(array $tables, Carbon $cutoff): array
    {
        $union = null;
        foreach ($tables as $table) {
            // The name is one of self::TARGETS, never an input.
            $query = $this->expired($table, $cutoff)->selectRaw("'{$table}' AS name")->limit(1);
            $union = $union === null ? $query : $union->unionAll($query);
        }
        $found = $union === null ? [] : DB::query()->fromSub($union, 'due')->pluck('name')->all();

        return array_values(array_intersect($tables, $found));
    }

    /**
     * Whether a target is kept for now because an event still waiting for consolidation is older than the cutoff.
     *
     * @param  string|list<string>  $target
     */
    public function blocked(string|array $target, Carbon $cutoff): bool
    {
        return array_intersect(self::tables($target), self::GUARDED) !== [] && $this->statsLocked($cutoff);
    }

    /**
     * The tables of a target, or the list itself when the caller names tables (the maintenance pass empties the
     * statistics and the segment counters together, behind one guard).
     *
     * @param  string|list<string>  $target
     * @return list<string>
     */
    public static function tables(string|array $target): array
    {
        return is_array($target) ? $target : self::TARGETS[$target];
    }

    /**
     * Rows each table would lose: an exact count, for a simulation. Nothing is deleted.
     *
     * @return array<string, int>
     */
    public function count(string $target, Carbon $cutoff): array
    {
        $counts = [];
        foreach (self::tables($target) as $table) {
            $counts[$table] = $this->expired($table, $cutoff)->count();
        }

        return $counts;
    }

    /**
     * Deletes what is older than the cutoff, at most $maxBatches batches of $limit rows per table.
     *
     * @param  string|list<string>  $target
     * @param  ?float  $deadline  When set, no further batch starts once microtime(true) has passed it; each table gets at least one.
     * @param  bool  $noteExpiry  Leave a note in the continuity log when rows were deleted (the automatic purges; an operator's purge writes its own entry)
     * @return array<string, int> Rows deleted by table; empty when the guard holds the target back.
     */
    public function purge(string|array $target, Carbon $cutoff, int $limit, int $maxBatches, bool $noteExpiry = false, ?float $deadline = null): array
    {
        if ($this->blocked($target, $cutoff)) {
            return [];
        }
        $tables = array_values(self::tables($target));
        $deleted = array_fill_keys($tables, 0);
        // One read for the usual case of nothing to delete, instead of one per table.
        foreach (count($tables) > 1 ? $this->due($tables, $cutoff) : $tables as $table) {
            for ($batch = 0; $batch < $maxBatches; $batch++) {
                $removed = $table === 'events' ? $this->eventsBatch($cutoff, $limit) : $this->tableBatch($table, $cutoff, $limit);
                $deleted[$table] += $removed;
                // A short batch was the last one.
                if ($removed < $limit || ($deadline !== null && microtime(true) >= $deadline)) {
                    break;
                }
            }
        }
        if ($noteExpiry && array_sum($deleted) > 0) {
            try {
                app(ContinuityLog::class)->expired($deleted, $cutoff);
            } catch (\Throwable $exception) {
                // The rows are gone for good: a missing note must not fail the pass.
                report($exception);
            }
        }

        return $deleted;
    }

    /** The first day (UTC) whose statistics are kept: a day of margin preserves every site's local retention day. */
    public static function statsDate(Carbon $cutoff): string
    {
        return $cutoff->copy()->utc()->subDay()->toDateString();
    }

    private function statsLocked(Carbon $cutoff): bool
    {
        return DB::table('events')->whereNull('processed_at')->where('received_at', '<', self::statsDate($cutoff))->exists();
    }

    /** The rows of a table that are older than the cutoff. */
    private function expired(string $table, Carbon $cutoff): Builder
    {
        $date = self::statsDate($cutoff);
        $query = DB::table($table);

        return match ($table) {
            'events' => $query->where('processed_at', '>', Quarantine::MARK)->where('received_at', '<', $cutoff),
            'goal_sessions' => $query->where('last_hit_at', '<', $cutoff),
            'measured_sessions' => $query->where('last_seen_at', '<', $date),
            'segment_sessions' => $query->where('first_seen_at', '<', $date),
            'share_links' => $query->where(fn ($query) => $query->where('expires_at', '<', $cutoff)->orWhere('revoked_at', '<', $cutoff)),
            default => $query->where('stat_date', '<', $date),
        };
    }

    /** One batch of the tables that are identified by their keys. */
    private function tableBatch(string $table, Carbon $cutoff, int $limit): int
    {
        $keys = $table === 'share_links' ? ['id'] : ['website_id', ...SiteTables::KEYS[$table]];
        $rows = $this->expired($table, $cutoff)->orderBy(self::AGE[$table] ?? 'stat_date')->limit($limit)->get($keys);
        if ($rows->isEmpty()) {
            return 0;
        }
        KeyedDelete::rows($table, $keys, $rows);
        if (in_array('website_id', $keys, true)) {
            app(ReportCache::class)->bump($rows->pluck('website_id')->unique());
        }

        return $rows->count();
    }

    /**
     * One batch of consolidated events. Their segment counters are completed first when the ledger does not know
     * them yet, so that a pending rebuild loses nothing (see Segments).
     */
    private function eventsBatch(Carbon $cutoff, int $limit): int
    {
        $ids = $this->expired('events', $cutoff)->orderBy('received_at')->orderBy('id')->limit($limit)->pluck('id');
        if ($ids->isEmpty()) {
            return 0;
        }

        return DB::transaction(function () use ($ids): int {
            $events = DB::table('events')->whereIn('id', $ids)->lockForUpdate()->get();
            $sites = DB::table('websites')->whereIn('id', $events->pluck('website_id')->unique())->whereNull('deleting_at')->get()->keyBy('id');
            app(ReportCache::class)->bump($sites->keys());
            $segments = app(Segments::class);
            $segments->begin($events);
            foreach ($events as $event) {
                if ($site = $sites->get($event->website_id)) {
                    $segments->ingest($event, $site);
                }
            }
            $segments->flush();
            DB::table('segment_events')->whereIn('event_id', $ids)->delete();

            return DB::table('events')->whereIn('id', $ids)->delete();
        });
    }
}
