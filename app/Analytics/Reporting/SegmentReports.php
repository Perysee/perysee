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

use App\Analytics\Aggregation\Quarantine;
use App\Analytics\Ingestion\Sources;
use App\Analytics\InstanceHealth;
use App\Models\Website;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SegmentReports
{
    public function query(Website $site, array $period, bool $hourly = false): Builder
    {
        $query = DB::table($hourly ? 'stats_segment_hourly' : 'stats_segment_daily')->where('website_id', $site->id)->whereBetween('stat_date', [$period['from'], $period['to']]);
        app(Filters::class)->apply($query, $period['filters'] ?? []);
        if (($period['source_group'] ?? '') === 'ai') {
            $query->whereNotNull('provider');
        }
        if (! empty($period['provider'])) {
            $query->where('provider', $period['provider']);
        }

        return $query;
    }

    /**
     * Asked several times by one screen (totals, series, goals), and it reads the raw events of the period: the
     * answer is kept for the request. A command has no request to keep it in and asks again each time.
     */
    public function coverage(Website $site, array $period): array
    {
        $request = request();
        if (! $request->route()) {
            return $this->computeCoverage($site, $period);
        }
        $key = 'segment-coverage:'.$site->id.':'.md5(json_encode($period));
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, $this->computeCoverage($site, $period));
        }

        return $request->attributes->get($key);
    }

    private function computeCoverage(Website $site, array $period): array
    {
        $retention = (int) app(InstanceHealth::class)->get('raw_retention_days', config('perysee.raw_retention_days', 90));
        // Left joins rather than "not exists": MariaDB materialises the latter, reading every segmented row.
        $pending = DB::table('events')->leftJoin('segment_events', 'segment_events.event_id', '=', 'events.id')->where('events.website_id', $site->id)->where('events.received_at', '>=', $period['start'])->where('events.received_at', '<', $period['end'])->where(fn ($q) => $q->whereNull('events.processed_at')->orWhere('events.processed_at', '!=', Quarantine::MARK))->whereNull('segment_events.event_id')->exists();
        // Set aside: missing for good until an update, not a reconstruction under way.
        $setAside = DB::table('events')->where('website_id', $site->id)->where('processed_at', Quarantine::MARK)->where('received_at', '>=', $period['start'])->where('received_at', '<', $period['end'])->exists();
        $old = Carbon::parse($period['from'], $site->timezone)->lt(now('UTC')->subDays($retention));
        $missingSessions = DB::table('measured_sessions')->leftJoin('segment_sessions', fn ($join) => $join->on('segment_sessions.website_id', '=', 'measured_sessions.website_id')->on('segment_sessions.session_key', '=', 'measured_sessions.session_key'))->where('measured_sessions.website_id', $site->id)->where('measured_sessions.first_seen_at', '>=', $period['start'])->where('measured_sessions.first_seen_at', '<', $period['end'])->whereNull('segment_sessions.session_key')->count();
        $unmeasured = [];
        foreach (array_keys($period['filters'] ?? []) as $dimension) {
            if (DB::table('stats_segment_daily')->where('website_id', $site->id)->whereBetween('stat_date', [$period['from'], $period['to']])->whereNull($dimension)->where('pageviews', '>', 0)->exists()) {
                $unmeasured[] = $dimension;
            }
        }

        return ['status' => $pending ? 'rebuilding' : ($old || $unmeasured || $missingSessions || $setAside ? 'partial' : 'available'), 'missing_sessions' => $missingSessions, 'raw_retention_days' => $retention, 'unmeasured_dimensions' => $unmeasured, 'message' => $pending ? 'Cross-filter reconstruction is pending. Counts are incomplete.' : ($setAside ? 'Some events could not be consolidated and are not counted. The Health page says how many.' : ($old || $unmeasured || $missingSessions ? 'Some historical events or dimensions are unavailable. Counts cover measured data only.' : 'Cross-filter statistics cover retained, measured events.'))];
    }

    public function overview(Website $site, array $period, array $base): array
    {
        $query = $this->query($site, $period);
        $totals = (clone $query)->selectRaw('SUM(pageviews) AS pageviews, SUM(custom_events) AS custom_events, SUM(sessions) AS sessions')->first();
        $eventOnly = ! empty($period['filters']['event']);
        $base['totals'] = ['pageviews' => $eventOnly ? null : (int) $totals->pageviews, 'custom_events' => (int) $totals->custom_events, 'sessions' => $eventOnly || $base['totals']['sessions'] === null ? null : (int) $totals->sessions, 'engaged_sessions' => null];
        $base['segment_coverage'] = $this->coverage($site, $period);
        if ($base['segment_coverage']['missing_sessions'] > 0) {
            $base['totals']['sessions'] = null;
            $base['availability']['sessions'] = 'partial';
        }
        $base['filters'] = $period['filters'];
        $base['coverage']['pageviews'] = $base['totals']['pageviews'];
        $base['coverage']['measured_pageviews'] = (int) (clone $query)->whereNotNull('device')->sum('pageviews');
        $base['coverage']['country_pageviews'] = (int) (clone $query)->whereNotNull('country')->sum('pageviews');

        return $base;
    }

    public function series(Website $site, array $period, array $base): array
    {
        $hourly = $period['granularity'] === 'hour';
        $key = $hourly ? 'bucket_start' : 'stat_date';
        $rows = $this->query($site, $period, $hourly)->select($key)->selectRaw('SUM(pageviews) AS pageviews, SUM(custom_events) AS custom_events, SUM(sessions) AS sessions')->groupBy($key)->get()->keyBy($key);
        $missingSessionContext = $this->coverage($site, $period)['missing_sessions'] > 0;
        foreach ($base as &$point) {
            $row = $rows->get($point['date']);
            $point['pageviews'] = ! empty($period['filters']['event']) ? null : (int) ($row->pageviews ?? 0);
            $point['custom_events'] = (int) ($row->custom_events ?? 0);
            $point['sessions'] = $missingSessionContext || $point['sessions'] === null || ! empty($period['filters']['event']) ? null : (int) ($row->sessions ?? 0);
        }

        return $base;
    }

    public function dimensionReport(Website $site, array $period, string $type, ?string $value): array
    {
        if (! in_array($type, Filters::DIMENSIONS, true)) {
            throw ValidationException::withMessages(['dimension' => 'Unsupported dimension.']);
        }
        if ($value !== null && $value !== '') {
            $period['filters'][$type] = [$type === 'source' ? app(Sources::class)->describe($value)['value'] : $value];
        }
        $metric = $type === 'event' ? 'custom_events' : 'pageviews';
        $query = $this->query($site, $period)->whereNotNull($type)->where($metric, '>', 0);
        $rows = (clone $query)->select($type.' AS value')->selectRaw('SUM('.$metric.') AS count')->groupBy($type)->orderByDesc('count')->orderBy($type)->limit($type === 'country' ? 300 : 100)->get()->map(function ($row) use ($type): array {
            $result = ['value' => $row->value, 'count' => (int) $row->count];

            return $type === 'source' ? $result + app(Sources::class)->describe($row->value) : $result;
        })->all();
        $daily = (clone $query)->select('stat_date')->selectRaw('SUM('.$metric.') AS count')->groupBy('stat_date')->get()->keyBy('stat_date');
        $series = [];
        for ($day = Carbon::parse($period['from']); $day->toDateString() <= $period['to']; $day->addDay()) {
            $date = $day->toDateString();
            $count = (int) ($daily->get($date)->count ?? 0);
            $series[] = ['date' => $date, 'label' => $date, 'pageviews' => $type === 'event' ? 0 : $count, 'custom_events' => $type === 'event' ? $count : 0, 'sessions' => null];
        }

        return ['map' => $type === 'country' ? $rows : [], 'total' => (int) (clone $query)->sum($metric), 'distinct_values' => (clone $query)->distinct()->count($type), 'granularity' => 'day', 'series' => $series, 'data' => array_slice($rows, 0, 100)];
    }

    public function options(Website $site, array $period, string $dimension, string $search): array
    {
        unset($period['filters'][$dimension]);

        return $this->query($site, $period)->whereNotNull($dimension)->when($search !== '', fn ($q) => $q->whereRaw('`'.$dimension.'` LIKE ? ESCAPE \'!\'', ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%']))->select($dimension.' AS value')->distinct()->orderBy($dimension)->limit(100)->pluck('value')->all();
    }
}
