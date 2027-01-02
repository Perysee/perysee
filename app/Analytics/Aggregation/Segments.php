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

namespace App\Analytics\Aggregation;

use App\Analytics\Continuity\ContinuityLog;
use App\Analytics\InstanceHealth;
use App\Analytics\Reporting\Filters;
use App\Analytics\Reporting\ReportCache;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Segments
{
    private const METRICS = ['pageviews', 'custom_events', 'sessions'];

    /**
     * Writes held back while a batch is open; null when every write is immediate.
     *
     * @var array{pending: list<array<string, mixed>>, known: array<int, true>, sessions: array<string, object>, dirty: array<string, true>, counters: array<string, array<string, array<string, mixed>>>}|null
     */
    private ?array $batch = null;

    /**
     * Reads a session's first measured time from the caller's in-memory state while a batch is open.
     *
     * @var (Closure(int, string): ?string)|null
     */
    private ?Closure $firstSeen = null;

    /**
     * Opens a batch: the existing segment state of these events is read once and every write is held until flush().
     *
     * @param  Collection<int, object>  $events
     * @param  (Closure(int, string): ?string)|null  $firstSeen  Reads a measured session's first time; it is read from the database once for the batch when null.
     */
    public function begin(Collection $events, ?Closure $firstSeen = null): void
    {
        $known = [];
        $sessions = [];
        $measured = [];
        if ($events->isNotEmpty()) {
            $known = array_fill_keys(DB::table('segment_events')->whereIn('event_id', $events->pluck('id'))->pluck('event_id')->all(), true);
            $sites = $events->pluck('website_id')->unique()->values();
            foreach ($events->pluck('session_key')->filter()->unique()->chunk(500) as $keys) {
                foreach (DB::table('segment_sessions')->whereIn('website_id', $sites)->whereIn('session_key', $keys->values())->get() as $row) {
                    $sessions[$row->website_id.'|'.$row->session_key] = $row;
                }
                if ($firstSeen === null) {
                    foreach (DB::table('measured_sessions')->whereIn('website_id', $sites)->whereIn('session_key', $keys->values())->get(['website_id', 'session_key', 'first_seen_at']) as $row) {
                        $measured[$row->website_id.'|'.$row->session_key] = $row->first_seen_at;
                    }
                }
            }
        }
        $this->firstSeen = $firstSeen ?? fn (int $site, string $key): ?string => $measured[$site.'|'.$key] ?? null;
        $this->batch = ['pending' => [], 'known' => $known, 'sessions' => $sessions, 'dirty' => [], 'counters' => []];
    }

    /**
     * Writes the held events, sessions and counters with one statement per table and chunk.
     */
    public function flush(): void
    {
        $batch = $this->batch;
        $this->batch = null;
        $this->firstSeen = null;
        if ($batch === null) {
            return;
        }
        foreach (array_chunk($batch['pending'], 500) as $rows) {
            DB::table('segment_events')->insertOrIgnore($rows);
        }
        $sessions = array_map(fn (string $slot): array => (array) $batch['sessions'][$slot], array_keys($batch['dirty']));
        foreach (array_chunk($sessions, 200) as $rows) {
            DB::table('segment_sessions')->upsert($rows, ['website_id', 'session_key'], ['first_event_id', 'first_seen_at', 'event_data']);
        }
        foreach ($batch['counters'] as $table => $rows) {
            $this->flushCounters($table, $rows);
        }
    }

    /** The only fields of an event that the dimensions and the date of a session start are computed from. */
    private const SNAPSHOT_FIELDS = ['received_at', 'event_type', 'event_name', 'path', 'referrer_host', 'source_value', 'dimensions_available', 'utm_source', 'utm_medium', 'utm_campaign', 'country_code', 'geo_available', 'device_type', 'device_brand', 'browser_name'];

    /**
     * What is kept of the first event of a session (segment_sessions and goal_sessions.event_data): the fields the
     * dimensions are computed from and nothing else. Never the properties, the value, the session key or the order
     * identifier of the event.
     */
    public static function snapshot(object $event): string
    {
        $kept = [];
        foreach (self::SNAPSHOT_FIELDS as $field) {
            $kept[$field] = $event->{$field} ?? null;
        }

        return json_encode($kept, JSON_THROW_ON_ERROR);
    }

    /**
     * The snapshot of a stored one, so that a row written before the fields were reduced compares equal to what would
     * be written now and is not rewritten for that reason alone.
     */
    public static function normalise(?string $stored): ?string
    {
        return $stored === null ? null : self::snapshot((object) json_decode($stored, true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * The first event of a measured session as the open batch currently knows it, or null.
     */
    public function firstEvent(int $site, string $key): ?object
    {
        $row = $this->batch['sessions'][$site.'|'.$key] ?? null;

        return $row ? (object) json_decode($row->event_data, true, flags: JSON_THROW_ON_ERROR) : null;
    }

    /**
     * @return bool False when the event had already been ingested.
     */
    public function ingest(object $event, object $site): bool
    {
        if ($this->batch !== null) {
            if (isset($this->batch['known'][$event->id])) {
                return false;
            }
            $this->batch['known'][$event->id] = true;
            $this->batch['pending'][] = ['event_id' => $event->id, 'website_id' => $site->id, 'received_at' => $event->received_at];
        } elseif (! DB::table('segment_events')->insertOrIgnore(['event_id' => $event->id, 'website_id' => $site->id, 'received_at' => $event->received_at])) {
            return false;
        }
        $this->increment($event, $site, $event->event_type === 1 ? 'pageviews' : 'custom_events', 1);
        if ($event->event_type !== 1 || ! $event->session_key) {
            return true;
        }
        $identity = ['website_id' => $site->id, 'session_key' => $event->session_key];
        $slot = $site->id.'|'.$event->session_key;
        $first = $this->batch !== null ? ($this->batch['sessions'][$slot] ?? null) : DB::table('segment_sessions')->where($identity)->first();
        if ($first && [Carbon::parse($first->first_seen_at)->getTimestampMs(), $first->first_event_id] <= [Carbon::parse($event->received_at)->getTimestampMs(), $event->id]) {
            return true;
        }
        if ($first) {
            $this->increment((object) json_decode($first->event_data, true, flags: JSON_THROW_ON_ERROR), $site, 'sessions', -1);
        }
        $known = $this->firstSeen !== null ? ($this->firstSeen)($site->id, $event->session_key) : DB::table('measured_sessions')->where($identity)->value('first_seen_at');
        if ($known && Carbon::parse($known)->lt(Carbon::parse($event->received_at))) {
            return true;
        }
        $this->increment($event, $site, 'sessions', 1);
        $values = ['first_event_id' => $event->id, 'first_seen_at' => $event->received_at, 'event_data' => self::snapshot($event)];
        if ($this->batch !== null) {
            $this->batch['sessions'][$slot] = (object) ($identity + $values);
            $this->batch['dirty'][$slot] = true;

            return true;
        }
        DB::table('segment_sessions')->updateOrInsert($identity, $values);

        return true;
    }

    private function increment(object $event, object $site, string $metric, int $delta): void
    {
        $dimensions = app(Filters::class)->values($event);
        $json = json_encode($dimensions, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $local = Carbon::parse($event->received_at, 'UTC')->setTimezone($site->timezone);
        foreach (['stats_segment_daily' => $local->copy()->startOfDay(), 'stats_segment_hourly' => $local->copy()->startOfHour()] as $table => $bucket) {
            $identity = ['website_id' => $site->id, 'bucket_start' => $bucket->utc()->toDateTimeString(), 'segment_hash' => hash('sha256', $json)];
            if ($this->batch !== null) {
                $key = implode('|', $identity);
                $this->batch['counters'][$table][$key] ??= ['identity' => $identity, 'json' => $json, 'insert' => $identity + $dimensions + ['stat_date' => $local->toDateString(), 'dimensions' => $json], 'metrics' => array_fill_keys(self::METRICS, 0)];
                $this->batch['counters'][$table][$key]['metrics'][$metric] += $delta;

                continue;
            }
            DB::table($table)->insertOrIgnore($identity + $dimensions + ['stat_date' => $local->toDateString(), 'dimensions' => $json]);
            $query = DB::table($table)->where($identity)->where('dimensions', $json);
            // Nothing to take back from a counter that is gone (see flushCounters).
            $change = $delta < 0 ? max($delta, -(int) (clone $query)->value($metric)) : $delta;
            if ($change !== 0 && $query->increment($metric, $change) !== 1) {
                throw new RefusedCounters('Segment identity collision.');
            }
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     */
    private function flushCounters(string $table, array $rows): void
    {
        $existing = [];
        $sites = array_values(array_unique(array_column(array_column($rows, 'identity'), 'website_id')));
        $buckets = array_values(array_unique(array_column(array_column($rows, 'identity'), 'bucket_start')));
        foreach (array_chunk(array_values(array_unique(array_column(array_column($rows, 'identity'), 'segment_hash'))), 500) as $hashes) {
            // The whole primary key: without the buckets, every batch would read the site's entire history.
            foreach (DB::table($table)->whereIn('website_id', $sites)->whereIn('bucket_start', $buckets)->whereIn('segment_hash', $hashes)
                ->get(['website_id', 'bucket_start', 'segment_hash', 'dimensions', ...self::METRICS]) as $row) {
                $existing[implode('|', [$row->website_id, $row->bucket_start, $row->segment_hash])] = $row;
            }
        }
        $additions = [];
        foreach ($rows as $key => $row) {
            $current = $existing[$key] ?? null;
            if ($current && $current->dimensions !== $row['json']) {
                throw new RefusedCounters('Segment identity collision.');
            }
            // A start can only be taken back from a counter that is still there: one that expired, or that was counted
            // under another value, is left alone rather than stopping the consolidation, the purge or the rebuild.
            foreach ($row['metrics'] as $metric => $delta) {
                if ($delta < 0) {
                    $row['metrics'][$metric] = max($delta, -(int) ($current->{$metric} ?? 0));
                }
            }
            if (array_filter($row['metrics']) === []) {
                continue;
            }
            if (min($row['metrics']) >= 0) {
                $additions[] = $row['insert'] + $row['metrics'];

                continue;
            }
            DB::table($table)->insertOrIgnore($row['insert']);
            DB::table($table)->where($row['identity'])->incrementEach(array_filter($row['metrics']));
        }
        $expressions = UpsertIncrement::columns(self::METRICS);
        foreach (array_chunk($additions, 200) as $chunk) {
            DB::table($table)->upsert($chunk, ['website_id', 'bucket_start', 'segment_hash'], $expressions);
        }
    }

    /**
     * Rebuilds the segments of processed events that were never ingested, in id order. Each run remembers the highest
     * event id it covered and the next one starts after it, so that a long rebuild reads each event once: the
     * aggregator ingests every later event itself, and the earlier ones it had not processed yet.
     */
    public function rebuild(int $limit = 500): int
    {
        $state = app(InstanceHealth::class)->get('segments_rebuild');
        $previous = (int) ($state['pending'] ?? 0);
        $through = (int) ($state['through'] ?? 0);
        if (($state['pending'] ?? null) === 0 && $through > 0 && (int) DB::table('events')->max('id') <= $through) {
            return 0;
        }
        $maria = in_array(DB::getDriverName(), ['mariadb', 'mysql'], true);
        $name = 'perysee:aggregate:'.substr(hash('sha256', DB::connection()->getDatabaseName()), 0, 32);
        if ($maria && (int) DB::selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$name])->acquired !== 1) {
            return 0;
        }
        try {
            return DB::transaction(function () use ($limit, $through, $previous): int {
                $latest = (int) DB::table('events')->max('id');
                $missing = fn (int $after) => DB::table('events')->where('id', '>', $after)->where('processed_at', '>', Quarantine::MARK)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('segment_events')->whereColumn('event_id', 'events.id'));
                $rows = $missing($through)->orderBy('id')->limit($limit)->get();
                $sites = DB::table('websites')->whereIn('id', $rows->pluck('website_id')->unique())->whereNull('deleting_at')->get()->keyBy('id');
                app(ReportCache::class)->bump($sites->keys());
                $this->begin($rows);
                foreach ($rows as $event) {
                    if ($site = $sites->get($event->website_id)) {
                        $this->ingest($event, $site);
                    }
                }
                $this->flush();
                $covered = $rows->count() < $limit ? $latest : (int) $rows->last()->id;
                // Counted once, then counted down: counting what is left at every run would read it all again.
                $pending = match (true) {
                    $rows->count() < $limit => 0,
                    $previous > $rows->count() => $previous - $rows->count(),
                    default => $missing($covered)->count(),
                };
                app(InstanceHealth::class)->put('segments_rebuild', ['at' => now('UTC')->toIso8601String(), 'processed' => $rows->count(), 'pending' => $pending, 'through' => $pending === 0 ? $latest : $covered]);
                if ($pending === 0 && ($rows->isNotEmpty() || $previous > 0)) {
                    // The rebuild is over: counters of past events now exist that did not before (in the transaction, so a replay leaves one entry).
                    app(ContinuityLog::class)->record('rebuild', null, ContinuityLog::NOTE, 'segments', ['target' => 'segments', 'through' => $latest], now('UTC')->toDateString());
                }

                return $rows->count();
            }, 3);
        } finally {
            if ($maria) {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
            }
        }
    }
}
