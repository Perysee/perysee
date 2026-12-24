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

use App\Analytics\InstanceHealth;
use App\Analytics\Reporting\ReportCache;
use App\Modules\Events\PassEvents;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PDOException;
use RuntimeException;
use Throwable;

class Aggregator
{
    /** Events one pass may set aside; past that the fault is not in the events, and the pass stops. */
    private const QUARANTINE_PER_PASS = 10;

    private ?string $lock = null;

    private ?array $siteIds = null;

    /** @var list<array{site: int, goal: int, version: int, count: int}> Conversions of the batch being written; only a committed batch is announced to modules. */
    private array $batchConversions = [];

    public function run(int $batch = 500, int $budgetSeconds = 15, ?array $siteIds = null): int
    {
        if ($batch < 1 || $batch > 1000 || $budgetSeconds < 1 || $budgetSeconds > 300) {
            throw new RuntimeException('Batch must be 1–1000 and budget 1–300 seconds.');
        }
        $maria = in_array(DB::getDriverName(), ['mariadb', 'mysql'], true);
        $name = 'perysee:aggregate:'.substr(hash('sha256', DB::connection()->getDatabaseName()), 0, 32);
        if ($maria && (int) DB::selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$name])->acquired !== 1) {
            return 0;
        }
        $this->lock = $maria ? $name : null;
        $this->siteIds = $siteIds;
        $deadline = hrtime(true) + $budgetSeconds * 1000000000;
        $count = 0;
        $pass = new PassEvents;
        $completed = false;
        $setAside = 0;
        try {
            do {
                try {
                    $processed = DB::transaction(fn (): int => $this->batch($batch), 3);
                } catch (UnreadableEvent $exception) {
                    if (++$setAside > self::QUARANTINE_PER_PASS) {
                        throw $exception->getPrevious();
                    }
                    // The batch is rolled back; it is read again without this event.
                    $this->quarantine($exception->eventId);
                    report($exception->getPrevious());
                    $processed = -1;

                    continue;
                }
                $count += $processed;
                $pass->committed($this->batchConversions);
            } while ($processed !== 0 && hrtime(true) < $deadline);
            app(InstanceHealth::class)->put('aggregate_success', now('UTC')->toIso8601String());
            app(InstanceHealth::class)->put('aggregate_error', null);
            $completed = true;

            return $count;
        } catch (Throwable $exception) {
            try {
                app(InstanceHealth::class)->put('aggregate_error', ['at' => now('UTC')->toIso8601String(), 'type' => class_basename($exception)]);
            } catch (Throwable) {
            }
            throw $exception;
        } finally {
            if ($this->lock) {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$this->lock]);
            }
            $this->lock = null;
            $sites = $this->siteIds;
            $this->siteIds = null;
            // Module events (ADR 005): after the commit and the unlock, never inside a transaction; they never throw.
            if ($completed) {
                $pass->finish($count, $processed !== 0, $sites === null);
            } else {
                // The pass failed, but its earlier batches are committed: their conversions are still announced
                // (not the completion or the backlog, which describe a pass that ended).
                $pass->publishConversions();
            }
        }
    }

    private function batch(int $limit): int
    {
        $this->batchConversions = [];
        if ($this->lock && (int) DB::selectOne('SELECT IS_USED_LOCK(?) = CONNECTION_ID() AS owned', [$this->lock])->owned !== 1) {
            throw new RuntimeException('Aggregation database lock was lost.');
        }
        $pending = fn () => DB::table('events')->whereNull('processed_at')->when($this->siteIds !== null, fn ($query) => $query->whereIn('website_id', $this->siteIds))->orderBy('id')->limit($limit)->lock($this->lock ? 'FOR UPDATE SKIP LOCKED' : true);
        $events = $pending()->get();
        // Read only when there is work: an idle pass keeps its number of queries.
        if ($events->isNotEmpty() && ($aside = $this->quarantined()) !== []) {
            $events = $pending()->whereNotIn('id', $aside)->get();
        }
        if ($events->isEmpty()) {
            return 0;
        }
        $sites = DB::table('websites')->whereIn('id', $events->pluck('website_id')->unique())->get()->keyBy('id');
        $daily = $hourly = $sessionDeltas = [];
        $dimensions = new DimensionCounters;
        $segments = app(Segments::class);
        $measured = $this->measuredSessions($events);
        $touched = [];
        $goals = app(Goals::class);
        $goals->begin($events);
        $properties = app(EventPropertyStats::class);
        $properties->begin();
        $segments->begin($events, function (int $site, string $key) use (&$measured): ?string {
            return isset($measured[$site.'|'.$key]) ? $measured[$site.'|'.$key]->first_seen_at : null;
        });
        foreach ($events as $event) {
            $site = $sites->get($event->website_id);
            if (! $site) {
                throw new RuntimeException('An event has no matching website; repair before aggregation.');
            }
            try {
                if ($site->deleting_at) {
                    continue;
                }
                if ($segments->ingest($event, $site)) {
                    $goals->ingest($event, $site);
                }
                [$date, $hour] = $this->buckets($event->received_at, $site->timezone);
                $properties->ingest($event, $site, $date);
                $mode = $event->tracking_mode ?? ($event->session_key ? 'sessions' : 'unknown');
                $metrics = ['pageviews' => $event->event_type === 1 ? 1 : 0, 'custom_events' => $event->event_type === 2 ? 1 : 0,
                    'sessions' => 0, 'session_pageviews' => $event->event_type === 1 && $mode === 'sessions' ? 1 : 0,
                    'unknown_pageviews' => $event->event_type === 1 && $mode === 'unknown' ? 1 : 0,
                    'country_pageviews' => $event->event_type === 1 && $event->geo_available ? 1 : 0,
                    'dimension_pageviews' => $event->event_type === 1 && $event->dimensions_available ? 1 : 0];
                $this->group($daily, $site->id, $date, $metrics);
                $this->group($hourly, $site->id, $hour, $metrics, $date);
                if ($event->event_type === 1) {
                    $values = ['path' => $event->path];
                    if ($event->browser_name !== null) {
                        $values['browser'] = $event->browser_name;
                    }
                    if ($event->device_brand !== null) {
                        $values['device_brand'] = $event->device_brand;
                    }
                    if ($event->geo_available) {
                        $values['country'] = $event->country_code ?: 'Unknown';
                    }
                    if ($event->dimensions_available) {
                        $values += ['source' => $event->source_value ?? ($event->referrer_host ?: 'Direct'), 'device' => $event->device_type ?: 'unknown'];
                        if ($event->utm_campaign || $event->utm_source || $event->utm_medium) {
                            $values['campaign'] = json_encode(['source' => $event->utm_source, 'medium' => $event->utm_medium, 'campaign' => $event->utm_campaign], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                        }
                    }
                } else {
                    $values = ['event' => $event->event_name ?: 'unknown'];
                }
                foreach ($values as $type => $value) {
                    $dimensions->add($site->id, $date, $type, $value);
                }
                if ($event->session_key) {
                    $slot = $site->id.'|'.$event->session_key;
                    $session = $measured[$slot] ?? null;
                    $received = Carbon::parse($event->received_at);
                    // A session closed by perysee:close-sessions that sees a pageview again after the idle delay is a
                    // new session in the same row; anything else that arrives for it changes nothing more.
                    $resumed = $session && $session->closed_at !== null && $event->event_type === 1
                        && $received->gt(Carbon::parse($session->last_seen_at)->addMinutes(SessionCloser::IDLE_MINUTES));
                    if ($event->event_type === 1 && (! $session || $resumed)) {
                        $measured[$slot] = (object) ['website_id' => $site->id, 'session_key' => $event->session_key, 'first_seen_at' => $event->received_at, 'last_seen_at' => $event->received_at,
                            'entry_path' => $event->path, 'last_path' => $event->path, 'pageviews' => 1, 'named_events' => 0, 'closed_at' => null];
                        $touched[$slot] = true;
                        $this->sessionDelta($sessionDeltas, $site->id, $date, $hour, 1);
                        $dimensions->add($site->id, $date, 'entry_path', $event->path);
                    } elseif ($session && $session->closed_at === null && $event->event_type === 1) {
                        $session->pageviews++;
                        if ($received->lt(Carbon::parse($session->first_seen_at))) {
                            [$oldDate, $oldHour] = $this->buckets($session->first_seen_at, $site->timezone);
                            $this->sessionDelta($sessionDeltas, $site->id, $oldDate, $oldHour, -1);
                            $this->sessionDelta($sessionDeltas, $site->id, $date, $hour, 1);
                            // Sessions open before the entry was measured have none to move.
                            if ($session->entry_path !== null) {
                                $dimensions->add($site->id, $oldDate, 'entry_path', $session->entry_path, -1);
                                $dimensions->add($site->id, $date, 'entry_path', $event->path);
                                $session->entry_path = $event->path;
                            }
                            $session->first_seen_at = $event->received_at;
                        }
                        if (! $received->lt(Carbon::parse($session->last_seen_at))) {
                            $session->last_seen_at = $event->received_at;
                            $session->last_path = $event->path;
                        }
                        $touched[$slot] = true;
                    } elseif ($session && $session->closed_at === null && $event->event_type === 2 && $event->event_name !== SessionCloser::NOT_ENGAGING_EVENT) {
                        $session->named_events++;
                        $touched[$slot] = true;
                    }
                }
            } catch (PDOException $exception) {
                // The database, not the event: the whole pass fails and is run again.
                throw $exception;
            } catch (Throwable $exception) {
                throw new UnreadableEvent((int) $event->id, $exception);
            }
        }
        $goals->flush($segments);
        $properties->flush();
        $this->batchConversions = $goals->conversions();
        $segments->flush();
        $this->saveMeasuredSessions($measured, $touched);
        $this->upsertCounters('stats_daily', $daily, ['website_id', 'stat_date']);
        $this->upsertCounters('stats_hourly', $hourly, ['website_id', 'bucket_start']);
        $dimensions->flush();
        foreach ($sessionDeltas as $delta) {
            foreach (['stats_daily' => ['stat_date', $delta['date']], 'stats_hourly' => ['bucket_start', $delta['hour']]] as $table => [$column, $bucket]) {
                $query = DB::table($table)->where('website_id', $delta['site'])->where($column, $bucket);
                if ($delta['count'] < 0 && (int) (clone $query)->value('sessions') < -$delta['count']) {
                    throw new RuntimeException('Cannot reposition a session outside the retained statistics.');
                }
                $query->increment('sessions', $delta['count']);
            }
        }
        foreach ($sites as $site) {
            if (! $site->deleting_at) {
                app(InstanceHealth::class)->put('aggregate_site:'.$site->id, now('UTC')->toIso8601String());
            }
        }
        // The cached reports of these sites are read again once the batch is committed.
        app(ReportCache::class)->bump($sites->keys());
        DB::table('events')->whereIn('id', $events->pluck('id'))->update(['processed_at' => now('UTC')->format('Y-m-d H:i:s.v')]);

        return $events->count();
    }

    /**
     * Events set aside by this version of Perysee. An update tries them again.
     *
     * @return list<int>
     */
    private function quarantined(): array
    {
        $stored = app(InstanceHealth::class)->get('aggregate_quarantine');

        return ($stored['version'] ?? null) === config('perysee.version') ? $stored['ids'] : [];
    }

    private function quarantine(int $eventId): void
    {
        app(InstanceHealth::class)->put('aggregate_quarantine', ['version' => config('perysee.version'), 'ids' => [...$this->quarantined(), $eventId]]);
    }

    /**
     * @param  Collection<int, object>  $events
     * @return array<string, object>
     */
    private function measuredSessions(Collection $events): array
    {
        $measured = [];
        $sites = $events->pluck('website_id')->unique()->values();
        foreach ($events->pluck('session_key')->filter()->unique()->chunk(500) as $keys) {
            foreach (DB::table('measured_sessions')->whereIn('website_id', $sites)->whereIn('session_key', $keys->values())->get() as $row) {
                $measured[$row->website_id.'|'.$row->session_key] = $row;
            }
        }

        return $measured;
    }

    /**
     * @param  array<string, object>  $measured
     * @param  array<string, true>  $touched
     */
    private function saveMeasuredSessions(array $measured, array $touched): void
    {
        $rows = array_map(fn (string $slot): array => (array) $measured[$slot], array_keys($touched));
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('measured_sessions')->upsert($chunk, ['website_id', 'session_key'], ['first_seen_at', 'last_seen_at', 'entry_path', 'last_path', 'pageviews', 'named_events', 'closed_at']);
        }
    }

    private function buckets(string $timestamp, string $timezone): array
    {
        $local = Carbon::parse($timestamp, 'UTC')->setTimezone($timezone);
        $date = $local->toDateString();
        $hour = $local->copy()->startOfHour()->utc()->toDateTimeString();

        return [$date, $hour];
    }

    private function group(array &$groups, int $site, string $bucket, array $metrics, ?string $date = null): void
    {
        $key = $site.'|'.$bucket;
        $groups[$key] ??= ['website_id' => $site, $date === null ? 'stat_date' : 'bucket_start' => $bucket] + ($date === null ? [] : ['stat_date' => $date]) + array_fill_keys(array_keys($metrics), 0);
        foreach ($metrics as $metric => $value) {
            $groups[$key][$metric] += $value;
        }
    }

    private function upsertCounters(string $table, array $groups, array $keys): void
    {
        if ($groups === []) {
            return;
        }
        DB::table($table)->upsert(array_values($groups), $keys, UpsertIncrement::columns(['pageviews', 'custom_events', 'sessions', 'session_pageviews', 'unknown_pageviews', 'dimension_pageviews', 'country_pageviews']));
    }

    private function sessionDelta(array &$deltas, int $site, string $date, string $hour, int $count): void
    {
        $key = $site.'|'.$hour;
        $deltas[$key] ??= ['site' => $site, 'date' => $date, 'hour' => $hour, 'count' => 0];
        $deltas[$key]['count'] += $count;
    }
}
