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

use App\Models\Website;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the goal screens show about movement: the conversions of each active goal against the previous period, its
 * daily conversions, the sessions behind them and the rate. Conversions are sessions that reached the goal, so they
 * (and the rate) are null on a site that does not measure sessions, and the percentages follow the verdict of the
 * comparison on sessions.
 */
class GoalTrends
{
    public function __construct(private GoalReports $goals, private SegmentReports $segments, private RowTrends $trends, private Reports $reports) {}

    /**
     * Every active goal (current version) by id.
     *
     * @return array<int, array<string, mixed>> `conversions`, `hits`, `sessions`, `rate`, `previous`, `previousRate`, `change`, `series`
     */
    public function forList(Website $site, array $period): array
    {
        $goals = DB::table('goals')->where('website_id', $site->id)->whereNull('archived_at')->get(['id', 'current_version']);
        if ($goals->isEmpty()) {
            return [];
        }
        $compares = RowTrends::compares($period);
        $previousPeriod = $compares ? $this->reports->previousPeriod($period, $site) : null;
        $ids = $goals->pluck('id')->all();
        $days = $this->trends->days($period);
        $index = array_flip($days);
        $version = $goals->pluck('current_version', 'id');
        $sessionsMode = $site->tracking_mode === 'sessions';
        $daily = [];
        foreach ($this->goalQuery($site, $ids, $period)->groupBy('goal_id', 'version', 'stat_date')->selectRaw('goal_id, version, stat_date, SUM(conversions) AS conversions, SUM(hits) AS hits')->cursor() as $row) {
            if ((int) $row->version === (int) $version[$row->goal_id]) {
                $daily[$row->goal_id][$row->stat_date] = $row;
            }
        }
        $before = [];
        foreach ($compares ? $this->goalQuery($site, $ids, $previousPeriod)->groupBy('goal_id', 'version')->selectRaw('goal_id, version, SUM(conversions) AS conversions')->get() : [] as $row) {
            if ((int) $row->version === (int) $version[$row->goal_id]) {
                $before[$row->goal_id] = (int) $row->conversions;
            }
        }
        $sessions = $this->sessions($site, $period);
        $previousSessions = $compares ? (int) $this->segments->query($site, $previousPeriod)->sum('sessions') : null;
        $rateAvailable = $sessionsMode && $this->segments->coverage($site, $period)['missing_sessions'] === 0;
        $allowed = $this->trends->verdict($site, $period, 'sessions')['percent_allowed'];
        $total = array_sum($sessions);

        $result = [];
        foreach ($ids as $id) {
            $series = [];
            $conversions = $hits = 0;
            foreach ($days as $day) {
                $row = $daily[$id][$day] ?? null;
                $count = (int) ($row->conversions ?? 0);
                $conversions += $count;
                $hits += (int) ($row->hits ?? 0);
                $series[] = ['date' => $day, 'conversions' => $sessionsMode ? $count : null, 'hits' => (int) ($row->hits ?? 0), 'sessions' => $rateAvailable ? ($sessions[$day] ?? 0) : null];
            }
            $previous = $before[$id] ?? 0;
            $result[(int) $id] = [
                'conversions' => $sessionsMode ? $conversions : null, 'hits' => $hits,
                'sessions' => $rateAvailable ? $total : null, 'rate' => $rateAvailable && $total ? round(100 * $conversions / $total, 1) : null,
                'previous' => $sessionsMode && $compares ? $previous : null,
                'previousRate' => $compares && $rateAvailable && $previousSessions ? round(100 * $previous / $previousSessions, 1) : null,
                'change' => $sessionsMode && $allowed ? RowTrends::percent($conversions, $previous) : null,
                'series' => $series,
            ];
        }

        return $result;
    }

    /**
     * The totals of one goal version against the previous period.
     *
     * @param  array<string, mixed>  $report  GoalReports::report() of the period
     * @return array<string, mixed>
     */
    public function forReport(Website $site, int $goal, int $version, array $period, array $report): array
    {
        $compares = RowTrends::compares($period);
        $previousPeriod = $compares ? $this->reports->previousPeriod($period, $site) : null;
        $sessionsMode = $report['mode'] === 'sessions';
        $conversions = $report['totals']['conversions'];
        $sessions = $report['totals']['sessions'];
        $previous = $sessionsMode && $compares ? (int) $this->goals->query($site, $goal, $version, $previousPeriod)->sum('conversions') : null;
        $previousSessions = $sessions === null || ! $compares ? null : (int) $this->segments->query($site, $previousPeriod)->sum('sessions');
        $previousRate = $previousSessions ? round(100 * $previous / $previousSessions, 2) : null;
        $verdict = $this->trends->verdict($site, $period, 'sessions');
        $allowed = $verdict['percent_allowed'];

        return [
            'conversions' => ['value' => $conversions, 'previous' => $previous, 'change' => $allowed && $conversions !== null && $previous !== null ? RowTrends::percent($conversions, $previous) : null],
            'sessions' => ['value' => $sessions, 'previous' => $previousSessions, 'change' => $allowed && $sessions !== null && $previousSessions !== null ? RowTrends::percent($sessions, $previousSessions) : null],
            'rate' => ['value' => $report['totals']['rate'], 'previous' => $previousRate, 'delta' => $report['totals']['rate'] !== null && $previousRate !== null ? round($report['totals']['rate'] - $previousRate, 2) : null,
                'change' => $allowed && $report['totals']['rate'] !== null && $previousRate ? (int) round(($report['totals']['rate'] - $previousRate) / $previousRate * 100) : null],
            'percent_allowed' => $allowed, 'reason' => $verdict['reason'],
        ];
    }

    /** @return array<string, int> sessions by day */
    private function sessions(Website $site, array $period): array
    {
        return $this->segments->query($site, $period)->groupBy('stat_date')->selectRaw('stat_date, SUM(sessions) AS sessions')->pluck('sessions', 'stat_date')->map(fn ($count): int => (int) $count)->all();
    }

    private function goalQuery(Website $site, array $ids, array $period): Builder
    {
        $query = DB::table('stats_goal_daily')->where('website_id', $site->id)->whereIn('goal_id', $ids)->whereBetween('stat_date', [$period['from'], $period['to']]);

        return app(Filters::class)->apply($query, $period['filters'] ?? []);
    }
}
