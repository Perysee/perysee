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

namespace App\Analytics\Reporting;

use App\Analytics\Insights\FunnelWorth;
use App\Analytics\Insights\JourneyWorth;
use App\Analytics\InstanceHealth;
use App\Models\Website;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class JourneyReports
{
    public function request(Website $site, array $payload): object
    {
        $payload['at'] = now('UTC')->toDateTimeString();
        $keyData = $payload;
        unset($keyData['at']);
        // One report per five-minute window: on an active site the newest event id changes all the time, so it is
        // only read for a new report, never part of the key. A demo site keeps its report until its events change.
        if ($site->is_demo) {
            $snapshot = $this->snapshot($site);
            $key = hash('sha256', json_encode([$site->id, $keyData, $snapshot, 'demo-snapshot'], JSON_THROW_ON_ERROR));
        } else {
            $key = hash('sha256', json_encode([$site->id, $keyData, intdiv(now()->timestamp, 300)], JSON_THROW_ON_ERROR));
            $existing = DB::table('journey_reports')->where('cache_key', $key)->first();
            if ($existing) {
                return $existing;
            }
            $snapshot = $this->snapshot($site);
        }
        DB::table('journey_reports')->insertOrIgnore(['website_id' => $site->id, 'cache_key' => $key, 'snapshot_id' => $snapshot, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);

        return DB::table('journey_reports')->where('cache_key', $key)->first();
    }

    private function snapshot(Website $site): int
    {
        return (int) DB::table('events')->where('website_id', $site->id)->max('id');
    }

    /**
     * The newest finished funnel report of a site for this funnel version, period and filters, or null. Read only:
     * it never asks for a calculation, so a caller cannot make the application write or scan events.
     *
     * @param  array<string, mixed>  $period  a result of Reports::period()
     */
    public function latestReady(Website $site, int $funnel, int $version, array $period): ?object
    {
        $from = $period['start']->toDateTimeString();
        $to = $period['end']->toDateTimeString();
        $rows = DB::table('journey_reports')->where('website_id', $site->id)->where('status', 'ready')->where('payload', 'like', '%"kind":"funnel"%')->orderByDesc('id')->limit(200)->get(['id', 'payload', 'updated_at']);
        foreach ($rows as $row) {
            $payload = json_decode($row->payload, true);
            if (is_array($payload) && ($payload['funnel_id'] ?? null) === $funnel && ($payload['version'] ?? null) === $version && ($payload['from'] ?? null) === $from && ($payload['to'] ?? null) === $to && ($payload['filters'] ?? []) == $period['filters']) {
                // The (large) result is read once, for the match only, not for the 200 candidates.
                $row->result = DB::table('journey_reports')->where('id', $row->id)->value('result');

                return $row;
            }
        }

        return null;
    }

    /** The "Worth knowing" card stored with a finished report, or null (not finished, too little data, older report). */
    public function worth(?object $report): ?array
    {
        if (! $report || ! $report->result) {
            return null;
        }
        $result = json_decode($report->result, true, flags: JSON_THROW_ON_ERROR);

        return $result['worth'] ?? null;
    }

    public function publicStatus(object $report): array
    {
        return ['id' => $report->id, 'status' => $report->status, 'scanned_events' => $report->scanned, 'excluded_sessions' => $report->excluded, 'updated_at' => $report->updated_at, 'error' => $report->error, 'data' => $report->result ? json_decode($report->result, true, flags: JSON_THROW_ON_ERROR) : null];
    }

    /**
     * Appends the events of a scan batch to their sessions, read and written a few sessions at a time: a session can
     * hold thousands of events, so neither the stored ones nor a statement may take the whole batch.
     *
     * @param  Collection<int, object>  $events
     */
    private function store(int $report, int $site, Collection $events): void
    {
        foreach ($events->groupBy('session_key')->chunk(50) as $sessions) {
            $existing = DB::table('journey_report_sessions')->where('report_id', $report)->whereIn('session_key', $sessions->keys())->get(['session_key', 'events', 'truncated'])->keyBy('session_key');
            $writes = [];
            $bytes = 0;
            foreach ($sessions as $key => $rows) {
                $stored = $existing->get($key);
                $items = $stored ? json_decode($stored->events, true, flags: JSON_THROW_ON_ERROR) : [];
                $all = array_merge($items, $rows->map(fn ($row) => (array) $row)->all());
                $json = json_encode(array_slice($all, 0, 10000), JSON_THROW_ON_ERROR);
                $writes[] = ['report_id' => $report, 'website_id' => $site, 'session_key' => (string) $key, 'events' => $json, 'truncated' => ($stored->truncated ?? false) || count($all) > 10000];
                // About a megabyte per statement, well under max_allowed_packet of a small server.
                if (($bytes += strlen($json)) > 1_000_000) {
                    $this->write($writes);
                    $writes = [];
                    $bytes = 0;
                }
            }
            $this->write($writes);
        }
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function write(array $rows): void
    {
        if ($rows !== []) {
            DB::table('journey_report_sessions')->upsert($rows, ['report_id', 'session_key'], ['website_id', 'events', 'truncated']);
        }
    }

    public function tick(int $batch = 500, ?array $siteIds = null): bool
    {
        $waiting = DB::table('journey_reports')->when($siteIds !== null, fn ($query) => $query->whereIn('website_id', $siteIds))->whereIn('status', ['scanning', 'reducing']);
        if (! $waiting->exists()) {
            return false;
        }

        return DB::transaction(function () use ($batch, $siteIds): bool {
            $report = DB::table('journey_reports')->when($siteIds !== null, fn ($query) => $query->whereIn('website_id', $siteIds))->whereIn('status', ['scanning', 'reducing'])->orderBy('id')->lockForUpdate()->first();
            if (! $report) {
                return false;
            }
            try {
                $site = Website::find($report->website_id);
                if (! $site || $site->deleting_at) {
                    DB::table('journey_reports')->where('id', $report->id)->update(['status' => 'error', 'error' => 'Site is unavailable.']);

                    return true;
                }
                $payload = json_decode($report->payload, true, flags: JSON_THROW_ON_ERROR);
                // The site's time zone is read at calculation time (days of the daily series); it is not part of the request.
                $payload['timezone'] = $site->timezone ?: 'UTC';
                $updates = ['updated_at' => now('UTC')];
                if ($report->status === 'scanning') {
                    $start = Carbon::parse($payload['from'], 'UTC')->subDay();
                    $end = Carbon::parse($payload['to'], 'UTC')->addDay();
                    $events = DB::table('events')->where('website_id', $site->id)->whereNotNull('session_key')->where('id', '>', $report->cursor)->where('id', '<=', $report->snapshot_id)->where('received_at', '>=', $start)->where('received_at', '<', $end)->orderBy('id')->limit($batch)->get();
                    $this->store($report->id, $site->id, $events);
                    $updates['cursor'] = $events->isEmpty() ? 0 : $events->last()->id;
                    $updates['scanned'] = $report->scanned + $events->count();
                    if ($events->count() < $batch) {
                        $updates['status'] = 'reducing';
                        $updates['cursor'] = 0;
                    }
                } else {
                    $state = $report->state ? json_decode($report->state, true, flags: JSON_THROW_ON_ERROR) : [];
                    $rows = DB::table('journey_report_sessions')->where('report_id', $report->id)->where('id', '>', $report->cursor)->orderBy('id')->limit(min(5, $batch))->get();
                    $excluded = (int) $report->excluded;
                    $firstSeen = $rows->isEmpty() ? collect() : DB::table('measured_sessions')->where('website_id', $site->id)->whereIn('session_key', $rows->pluck('session_key'))->pluck('first_seen_at', 'session_key');
                    foreach ($rows as $row) {
                        $events = json_decode($row->events, true, flags: JSON_THROW_ON_ERROR);
                        $first = min(array_column($events, 'received_at'));
                        $known = $firstSeen[$row->session_key] ?? null;
                        if ($row->truncated || ($known && Carbon::parse($known)->lt(Carbon::parse($first)))) {
                            $excluded++;
                        } else {
                            app(FunnelEngine::class)->consume($state, $events, $payload);
                        }
                    }
                    $updates['excluded'] = $excluded;
                    $updates['state'] = json_encode($state, JSON_THROW_ON_ERROR);
                    $updates['cursor'] = $rows->isEmpty() ? $report->cursor : $rows->last()->id;
                    if ($rows->count() < min(5, $batch)) {
                        $result = app(FunnelEngine::class)->finish($state, $payload);
                        $days = (int) app(InstanceHealth::class)->get('raw_retention_days', config('perysee.raw_retention_days', 90));
                        $partial = Carbon::parse($payload['from'], 'UTC')->subDay()->lt(now('UTC')->subDays($days));
                        $result['coverage'] = ['status' => $partial || $excluded ? 'partial' : 'available', 'excluded_sessions' => $excluded, 'raw_retention_days' => $days, 'message' => 'Based on retained session events. Truncated sessions are excluded; past purged sequences cannot be reconstructed.'];
                        $notes = [];
                        if ($excluded) {
                            $notes[] = $excluded === 1
                                ? __('1 session was left out: it is longer than :cap events or began before the retained events.', ['cap' => number_format(10000)])
                                : __(':count sessions were left out: they are longer than :cap events or began before the retained events.', ['count' => number_format($excluded), 'cap' => number_format(10000)]);
                        }
                        if ($partial) {
                            $notes[] = __('The period reaches back before the retained raw events (:days days), so earlier sessions are missing.', ['days' => $days]);
                        }
                        if (($result['limit_sessions'] ?? 0) > 0) {
                            $notes[] = __(':count sessions go beyond eight actions and are shown as "Depth limit".', ['count' => number_format($result['limit_sessions'])]);
                        }
                        $result['coverage']['notes'] = $notes;
                        if ($partial || $excluded) {
                            $result['conversion_rate'] = null;
                            foreach ($result['steps'] as &$step) {
                                $step['rate'] = null;
                            }
                            unset($step);
                            if ($payload['kind'] === 'funnel') {
                                $result['daily']['average'] = null;
                                foreach (['daily' => 'series', 'by_channel' => null, 'by_device' => null] as $group => $inner) {
                                    $rows = $inner ? $result[$group][$inner] : $result[$group];
                                    foreach ($rows as &$row) {
                                        $row['rate'] = null;
                                    }
                                    unset($row);
                                    $inner ? $result[$group][$inner] = $rows : $result[$group] = $rows;
                                }
                            }
                        }
                        $result['worth'] = $payload['kind'] === 'funnel' ? app(FunnelWorth::class)->for($site, $payload, $result) : app(JourneyWorth::class)->for($site, $payload, (int) $result['entries'], $state['paths'] ?? []);
                        $updates['result'] = json_encode($result, JSON_THROW_ON_ERROR);
                        $updates['status'] = 'ready';
                        $updates['state'] = null;
                    }
                }
                DB::table('journey_reports')->where('id', $report->id)->update($updates);
                if (($updates['status'] ?? '') === 'ready') {
                    DB::table('journey_report_sessions')->where('report_id', $report->id)->delete();
                }
            } catch (Throwable $exception) {
                DB::table('journey_reports')->where('id', $report->id)->update(['status' => 'error', 'error' => str_starts_with($exception->getMessage(), 'Too many distinct paths.') ? $exception->getMessage() : 'Calculation failed ('.class_basename($exception).'). Retry with a new report.', 'updated_at' => now('UTC')]);
            }

            return true;
        }, 3);
    }
}
