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

use App\Analytics\Continuity\ContinuityLog;
use App\Analytics\InstanceHealth;
use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The overview, the series and the comparison of several sites at once, as the dashboard shows them. Each table is read
 * once for all the sites, over the widest range they need, then handed to the reports of each site as reads already
 * made: the figures are those of {@see Reports} site by site, for a fixed number of queries.
 */
final class SiteSummaries
{
    public function __construct(private readonly Reports $reports, private readonly ContinuityLog $continuity, private readonly ReportCache $cache) {}

    /**
     * @param  Collection<int, Website>  $sites
     * @return array{periods: array<int, array<string, mixed>>, summaries: array<int, array>, charts: array<int, array>, comparisons: array<int, array>}
     */
    public function for(Collection $sites, Request $request): array
    {
        $result = ['periods' => [], 'summaries' => [], 'charts' => [], 'comparisons' => []];
        if ($sites->isEmpty()) {
            return $result;
        }
        $periods = $previous = [];
        foreach ($sites as $site) {
            $periods[$site->id] = $this->reports->period($request, $site);
            if ($periods[$site->id]['compare'] === 'previous') {
                $previous[$site->id] = $this->reports->previousPeriod($periods[$site->id], $site);
            }
        }
        $ids = $sites->pluck('id')->all();
        // Whether events wait, for all the sites in one read: the cache keys depend on it.
        $pending = array_fill_keys($ids, false);
        foreach (DB::table('events')->whereNull('processed_at')->whereIn('website_id', $ids)->distinct()->pluck('website_id') as $id) {
            $pending[(int) $id] = true;
        }
        $this->cache->knowPending($pending);
        foreach ($sites as $site) {
            [$found, $cached] = $this->cache->lookup($site, 'summary', [$periods[$site->id], $previous[$site->id] ?? null]);
            if ($found) {
                $result['periods'][$site->id] = $periods[$site->id];
                foreach (['summaries', 'charts', 'comparisons'] as $part) {
                    if (array_key_exists($part, $cached)) {
                        $result[$part][$site->id] = $cached[$part];
                    }
                }
            }
        }
        // Only the sites the cache did not have are read, still in one batch.
        $sites = $sites->reject(fn (Website $site): bool => isset($result['periods'][$site->id]))->values();
        if ($sites->isEmpty()) {
            return $this->ordered($result, $ids);
        }
        $periods = array_intersect_key($periods, array_flip($sites->pluck('id')->all()));
        $previous = array_intersect_key($previous, $periods);
        $all = [...array_values($periods), ...array_values($previous)];
        $ids = $sites->pluck('id')->all();
        $daily = $this->rows('stats_daily', $ids, $all);
        $hourly = $this->rows('stats_hourly', $ids, array_values(array_filter($all, fn (array $period): bool => $period['granularity'] === 'hour')));
        $history = DB::table('site_measurement_periods')->whereIn('website_id', $ids)->where('started_at', '<', $this->latest($all, 'end'))
            ->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>', $this->earliest($all, 'start')))
            ->orderBy('started_at')->get(['website_id', 'started_at', 'ended_at', 'mode'])->groupBy('website_id');
        $state = app(InstanceHealth::class)->many([...array_map(fn (int $id): string => 'aggregate_site:'.$id, $ids), 'attribution_v2_since']);
        $changes = $previous === [] ? [] : $this->continuity->betweenForSites($sites->filter(fn (Website $site): bool => isset($previous[$site->id]))->mapWithKeys(fn (Website $site): array => [$site->id => [$site, $previous[$site->id]['from'], $periods[$site->id]['to']]])->all());

        foreach ($sites as $site) {
            $period = $periods[$site->id];
            $known = $this->known($daily->get($site->id), $hourly->get($site->id), $history->get($site->id), $period);
            $known['freshness'] = ['aggregated_at' => $state['aggregate_site:'.$site->id] ?? null, 'pending' => $pending[$site->id]];
            $summary = $this->reports->overview($site, $period, $known);
            $summary['attribution_v2_since'] = $state['attribution_v2_since'] ?? null;
            $result['periods'][$site->id] = $period;
            $result['summaries'][$site->id] = $summary;
            $result['charts'][$site->id] = $this->reports->series($site, $period, $known);
            if (isset($previous[$site->id])) {
                $before = $this->known($daily->get($site->id), $hourly->get($site->id), $history->get($site->id), $previous[$site->id]);
                $result['comparisons'][$site->id] = $this->reports->comparison($site, $period, $summary, totalsOnly: true, withSeries: true, previous: $previous[$site->id], known: $before + ['changes' => $changes[$site->id] ?? []]);
            }
            $this->cache->store($site, 'summary', [$period, $previous[$site->id] ?? null], ['summaries' => $summary, 'charts' => $result['charts'][$site->id]]
                + (isset($previous[$site->id]) ? ['comparisons' => $result['comparisons'][$site->id]] : []));
        }

        return $this->ordered($result, array_keys($pending));
    }

    /**
     * The parts in the order of the sites, whether they came from the cache or from the batch.
     *
     * @param  list<int>  $ids
     */
    private function ordered(array $result, array $ids): array
    {
        foreach ($result as $part => $values) {
            $result[$part] = array_replace(array_intersect_key(array_flip($ids), $values), $values);
        }

        return $result;
    }

    /**
     * The rows of a stats table for the sites, from the earliest local day to the latest one of the periods.
     *
     * @param  list<int>  $ids
     * @param  list<array<string, mixed>>  $periods
     * @return Collection<int, Collection<int, object>>
     */
    private function rows(string $table, array $ids, array $periods): Collection
    {
        if ($periods === []) {
            return collect();
        }
        $from = min(array_column($periods, 'from'));
        $to = max(array_column($periods, 'to'));

        return DB::table($table)->whereIn('website_id', $ids)->whereBetween('stat_date', [$from, $to])->get()->groupBy('website_id');
    }

    /**
     * What the reports of one period would have read themselves, taken from the rows of all the sites.
     *
     * @return array{rows: Collection, hourly: Collection, history: list<array{started_at: string, ended_at: ?string, mode: string}>}
     */
    private function known(?Collection $daily, ?Collection $hourly, ?Collection $history, array $period): array
    {
        $within = fn (object $row): bool => $row->stat_date >= $period['from'] && $row->stat_date <= $period['to'];

        return [
            'rows' => ($daily ?? collect())->filter($within)->values(),
            'hourly' => ($hourly ?? collect())->filter($within)->values(),
            'history' => ($history ?? collect())
                ->filter(fn (object $row): bool => Carbon::parse($row->started_at, 'UTC')->lt($period['end']) && ($row->ended_at === null || Carbon::parse($row->ended_at, 'UTC')->gt($period['start'])))
                ->map(fn (object $row): array => ['started_at' => $row->started_at, 'ended_at' => $row->ended_at, 'mode' => $row->mode])->values()->all(),
        ];
    }

    /** @param  list<array<string, mixed>>  $periods */
    private function earliest(array $periods, string $bound): Carbon
    {
        return collect($periods)->pluck($bound)->sortBy(fn (Carbon $at): int => $at->getTimestamp())->first();
    }

    /** @param  list<array<string, mixed>>  $periods */
    private function latest(array $periods, string $bound): Carbon
    {
        return collect($periods)->pluck($bound)->sortByDesc(fn (Carbon $at): int => $at->getTimestamp())->first();
    }
}
