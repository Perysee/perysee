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

use App\Analytics\Aggregation\Goals;
use App\Analytics\InstanceHealth;
use App\Goals\PathMatcher;
use App\Models\Website;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GoalReports
{
    public const BREAKDOWNS = ['source', 'campaign', 'country', 'device'];

    /** A goal of this site, or null: a goal of another site is never found. */
    public function definition(Website $site, int $id): ?object
    {
        return DB::table('goals')->where('website_id', $site->id)->where('id', $id)->first();
    }

    /** One version of a goal (its current one by default), or null when it does not exist. */
    public function version(object $definition, ?int $version = null): ?object
    {
        return DB::table('goal_versions')->where('goal_id', $definition->id)->where('version', $version ?? $definition->current_version)->first();
    }

    /**
     * The paths a path goal would count, most viewed first over the last 30 local days, read from the daily statistics.
     *
     * @return list<array{path: string, pageviews: int}>
     */
    public function previewPaths(Website $site, string $match, string $pattern, int $limit = 5): array
    {
        $today = now($site->timezone ?: 'UTC');
        $like = PathMatcher::like($match, $pattern);
        // The LIKE pre-filter may keep more than the matcher (case and accents on MariaDB): read a bounded margin.
        $rows = DB::table('stats_dimension_daily')->where('website_id', $site->id)->where('dimension_type', 'path')
            ->whereBetween('stat_date', [$today->copy()->subDays(29)->toDateString(), $today->toDateString()])
            ->when($like === null, fn ($query) => $query->where('dimension_value', $pattern), fn ($query) => $query->whereRaw("dimension_value LIKE ? ESCAPE '!'", [$like]))
            ->groupBy('dimension_hash', 'dimension_value')->selectRaw('dimension_value, SUM(metric_count) AS pageviews')
            ->orderByDesc('pageviews')->orderBy('dimension_value')->limit(max(1, $limit) * 20)->get();

        return $rows->filter(fn (object $row): bool => PathMatcher::matches($match, $pattern, $row->dimension_value))->take($limit)
            ->map(fn (object $row): array => ['path' => $row->dimension_value, 'pageviews' => (int) $row->pageviews])->values()->all();
    }

    /**
     * Every active goal of the site in its current version, with its conversions and hits over the period (two reads).
     * Conversions are null when the site does not measure sessions, as in report().
     *
     * @return list<array{id: int, name: string, version: int, type: string, value: string, match: string, conversions: int|null, hits: int}>
     */
    public function activeWithConversions(Website $site, array $period): array
    {
        return app(ReportCache::class)->remember($site, 'goals', [$period], fn (): array => $this->computeActiveWithConversions($site, $period));
    }

    private function computeActiveWithConversions(Website $site, array $period): array
    {
        $goals = DB::table('goals')->join('goal_versions', fn ($join) => $join->on('goal_versions.goal_id', '=', 'goals.id')->on('goal_versions.version', '=', 'goals.current_version'))
            ->where('goals.website_id', $site->id)->whereNull('goals.archived_at')->orderBy('goals.id')
            ->get(['goals.id', 'goals.name', 'goals.current_version', 'goal_versions.type', 'goal_versions.value', 'goal_versions.match_mode']);
        if ($goals->isEmpty()) {
            return [];
        }
        $totals = DB::table('stats_goal_daily')->where('website_id', $site->id)->whereIn('goal_id', $goals->pluck('id'))->whereBetween('stat_date', [$period['from'], $period['to']])
            ->groupBy('goal_id', 'version')->selectRaw('goal_id, version, SUM(conversions) AS conversions, SUM(hits) AS hits')->get()->keyBy(fn ($row): string => $row->goal_id.'|'.$row->version);
        $sessions = $site->tracking_mode === 'sessions';

        return $goals->map(function (object $goal) use ($totals, $sessions): array {
            $row = $totals->get($goal->id.'|'.$goal->current_version);

            return ['id' => (int) $goal->id, 'name' => $goal->name, 'version' => (int) $goal->current_version, 'type' => $goal->type, 'value' => $goal->value, 'match' => $goal->match_mode ?? 'exact', 'conversions' => $sessions ? (int) ($row->conversions ?? 0) : null, 'hits' => (int) ($row->hits ?? 0)];
        })->all();
    }

    public function query(Website $site, int $goal, int $version, array $period): Builder
    {
        $query = DB::table('stats_goal_daily')->where('website_id', $site->id)->where('goal_id', $goal)->where('version', $version)->whereBetween('stat_date', [$period['from'], $period['to']]);

        return app(Filters::class)->apply($query, $period['filters'] ?? []);
    }

    /**
     * Conversions, rate and breakdowns of one goal version. A site that does not measure sessions has no
     * conversion to count, only the hits on the goal: the rate and the conversions are then null.
     *
     * @return array<string, mixed>
     */
    public function report(Website $site, int $goal, int $version, array $period): array
    {
        return app(ReportCache::class)->remember($site, 'goal', [$goal, $version, $period], fn (): array => $this->computeReport($site, $goal, $version, $period));
    }

    private function computeReport(Website $site, int $goal, int $version, array $period): array
    {
        $sessionsMode = $site->tracking_mode === 'sessions';
        $coverage = $this->coverage($site, $goal, $version, $period);
        $segments = app(SegmentReports::class);
        $rateAvailable = $sessionsMode && $coverage['missing_sessions'] === 0;
        $totals = (clone $this->query($site, $goal, $version, $period))->selectRaw('SUM(conversions) AS conversions, SUM(hits) AS hits, SUM(value_sum) AS value_sum, SUM(valued_hits) AS valued_hits')->first();
        $sessions = (int) (clone $segments->query($site, $period))->sum('sessions');
        $conversions = (int) $totals->conversions;

        $goalDaily = $this->query($site, $goal, $version, $period)->select('stat_date')->selectRaw('SUM(conversions) AS conversions, SUM(hits) AS hits, SUM(value_sum) AS value_sum')->groupBy('stat_date')->get()->keyBy('stat_date');
        $sessionDaily = $segments->query($site, $period)->select('stat_date')->selectRaw('SUM(sessions) AS sessions')->groupBy('stat_date')->get()->keyBy('stat_date');
        $series = [];
        for ($day = Carbon::parse($period['from']); $day->toDateString() <= $period['to']; $day->addDay()) {
            $date = $day->toDateString();
            $daily = (int) ($goalDaily->get($date)->conversions ?? 0);
            $daySessions = (int) ($sessionDaily->get($date)->sessions ?? 0);
            $series[] = ['date' => $date, 'label' => $date, 'conversions' => $sessionsMode ? $daily : null, 'hits' => (int) ($goalDaily->get($date)->hits ?? 0), 'amount' => $this->money((int) ($goalDaily->get($date)->value_sum ?? 0)), 'sessions' => $rateAvailable ? $daySessions : null, 'rate' => $rateAvailable ? $this->rate($daily, $daySessions) : null];
        }
        $breakdown = [];
        foreach (self::BREAKDOWNS as $dimension) {
            $breakdown[$dimension] = $this->breakdown($site, $goal, $version, $period, $dimension, $sessionsMode, $rateAvailable);
        }

        return [
            'mode' => $sessionsMode ? 'sessions' : 'pageviews',
            'totals' => ['conversions' => $sessionsMode ? $conversions : null, 'hits' => (int) $totals->hits, 'sessions' => $rateAvailable ? $sessions : null, 'rate' => $rateAvailable ? $this->rate($conversions, $sessions) : null],
            // The value of the hits, apart from the totals so that the figures above keep their shape.
            'amounts' => ['currency' => $site->currency, 'total' => $this->money((int) $totals->value_sum), 'valued_hits' => (int) $totals->valued_hits, 'average' => $this->average((int) $totals->value_sum, (int) $totals->valued_hits)],
            'series' => $series, 'breakdown' => $breakdown, 'coverage' => $coverage, 'filters' => $period['filters'] ?? [],
        ];
    }

    /**
     * @return list<array{value: string, label: string, conversions: int|null, hits: int, sessions: int|null, rate: float|null}>
     */
    private function breakdown(Website $site, int $goal, int $version, array $period, string $dimension, bool $sessionsMode, bool $rateAvailable): array
    {
        $metric = $sessionsMode ? 'conversions' : 'hits';
        $rows = $this->query($site, $goal, $version, $period)->whereNotNull($dimension)->select($dimension.' AS value')->selectRaw('SUM(conversions) AS conversions, SUM(hits) AS hits, SUM(value_sum) AS value_sum, SUM(valued_hits) AS valued_hits')->groupBy($dimension)
            ->havingRaw('SUM('.$metric.') > 0')->orderByDesc(DB::raw('SUM('.$metric.')'))->orderBy($dimension)->limit(100)->get();
        $sessions = $rateAvailable && $rows->isNotEmpty()
            ? app(SegmentReports::class)->query($site, $period)->whereIn($dimension, $rows->pluck('value'))->select($dimension.' AS value')->selectRaw('SUM(sessions) AS sessions')->groupBy($dimension)->pluck('sessions', 'value')
            : collect();

        return $rows->map(function ($row) use ($dimension, $sessionsMode, $rateAvailable, $sessions): array {
            $count = $rateAvailable ? (int) ($sessions->get($row->value) ?? 0) : null;

            return ['value' => $row->value, 'label' => $dimension === 'campaign' ? $this->campaign($row->value) : $row->value, 'conversions' => $sessionsMode ? (int) $row->conversions : null, 'hits' => (int) $row->hits, 'amount' => $this->money((int) $row->value_sum), 'valued_hits' => (int) $row->valued_hits, 'average' => $this->average((int) $row->value_sum, (int) $row->valued_hits), 'sessions' => $count, 'rate' => $rateAvailable ? $this->rate((int) $row->conversions, $count) : null];
        })->all();
    }

    /**
     * Thousandths of the site currency as an amount.
     */
    private function money(int $thousandths): int|float
    {
        return round($thousandths / 1000, 3);
    }

    /**
     * The mean value of the hits that carried one; hits without value do not lower it.
     */
    private function average(int $thousandths, int $valued): ?float
    {
        return $valued > 0 ? round($thousandths / $valued / 1000, 2) : null;
    }

    private function rate(int $conversions, ?int $sessions): ?float
    {
        return $sessions ? round(100 * $conversions / $sessions, 2) : null;
    }

    private function campaign(string $json): string
    {
        $data = json_decode($json, true);
        $parts = array_filter([$data['campaign'] ?? null, ($data['source'] ?? null) ? trim(($data['source'] ?? '').' / '.($data['medium'] ?? ''), ' /') : null]);

        return $parts ? implode(' — ', $parts) : $json;
    }

    /**
     * What the figures cover: the session denominator, the goal backfill, and the retention of the raw events a
     * goal defined after the fact is counted from.
     *
     * @return array{status: string, missing_sessions: int, not_reconstructible: bool, backfilling: bool, message: string}
     */
    public function coverage(Website $site, int $goal, int $version, array $period): array
    {
        return app(ReportCache::class)->remember($site, 'goalCoverage', [$goal, $version, $period], fn (): array => $this->computeCoverage($site, $goal, $version, $period));
    }

    private function computeCoverage(Website $site, int $goal, int $version, array $period): array
    {
        $segment = app(SegmentReports::class)->coverage($site, $period);
        $retention = (int) app(InstanceHealth::class)->get('raw_retention_days', config('perysee.raw_retention_days', 90));
        $created = DB::table('goal_versions')->where('goal_id', $goal)->where('version', $version)->value('created_at');
        $beyond = $created !== null && Carbon::parse($created, 'UTC')->gt($period['start']) && $period['start']->lt(now('UTC')->subDays($retention));
        $backfilling = app(Goals::class)->backfilling($goal, $version);
        $missing = (int) $segment['missing_sessions'];
        $status = $backfilling || $segment['status'] === 'rebuilding' ? 'rebuilding' : ($beyond || $missing > 0 || $segment['status'] === 'partial' ? 'partial' : 'available');
        $message = match (true) {
            $backfilling => 'This goal is still being counted over past events. Figures are incomplete.',
            $beyond => 'This goal was defined after the raw events of part of this period were deleted, so earlier conversions cannot be reconstructed.',
            $missing > 0 => 'Some sessions of this period are not measured yet, so the conversion rate is unavailable.',
            default => 'Conversions cover measured sessions of the retained period.',
        };

        return ['status' => $status, 'missing_sessions' => $missing, 'not_reconstructible' => $beyond, 'backfilling' => $backfilling, 'message' => $message, 'raw_retention_days' => $retention];
    }
}
