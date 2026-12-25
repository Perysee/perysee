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

use App\Analytics\Insights\AiShare;
use App\Analytics\Insights\BestCampaign;
use App\Analytics\Insights\DaysAhead;
use App\Analytics\Insights\DominantRegion;
use App\Analytics\Insights\GrowingSource;
use App\Analytics\Insights\MainGoal;
use App\Models\Website;

/**
 * The properties that the redesigned report screens read on top of the ones they already had. Everything here is
 * additive: the rows of the report keep their fields and gain `previous`, `change` and (for some reports) `series`,
 * and the screens get their own blocks (`channels`, `campaigns`, `countryRegions`...). Each block is a handful of
 * grouped reads of the consolidated statistics, and each `worth` is the one insight of the screen, or null.
 */
class SectionReports
{
    /** Countries drawn with a daily curve, and rows of "Top pages" and "Top sources". */
    public const COUNTRY_SERIES = 8;

    public const TOP_ROWS = 7;

    public function __construct(private RowTrends $trends, private Reports $reports, private ChannelReports $channels, private CountryReports $countries, private CampaignReports $campaigns, private TrafficReports $traffic) {}

    /**
     * The extra properties of a section page and the report with its rows enriched.
     *
     * @param  array<string, mixed>  $report  the overview of the period
     * @param  array<string, mixed>|null  $dimensionReport
     * @return array<string, mixed>
     */
    public function section(Website $site, array $period, string $section, string $dimension, array $report, ?array $dimensionReport): array
    {
        return $this->cache()->remember($site, 'section', [$period, $section, $dimension, md5(json_encode($dimensionReport))], fn (): array => $this->computeSection($site, $period, $section, $dimension, $report, $dimensionReport));
    }

    private function cache(): ReportCache
    {
        return app(ReportCache::class);
    }

    private function computeSection(Website $site, array $period, string $section, string $dimension, array $report, ?array $dimensionReport): array
    {
        $props = ['days' => $this->trends->days($period), 'worth' => null];
        if ($dimensionReport === null) {
            return $props;
        }
        $rows = $dimensionReport['data'];
        $sessionRows = in_array($dimension, DimensionReports::SESSION_DIMENSIONS, true);
        $metric = $section === 'events' ? 'custom_events' : ($sessionRows ? 'sessions' : 'pageviews');
        $props['rowChange'] = $this->trends->verdict($site, $period, $metric);

        switch ($section) {
            case 'sources':
                $channels = $this->channels->report($site, $period);
                $rows = $this->trends->enrich($site, $period, 'source', $rows, RowTrends::SERIES_ROWS);
                foreach ($rows as &$row) {
                    $key = $channels['channelOf'][$row['value']] ?? Channels::classify((string) $row['value']);
                    $row['channel'] = $key;
                    $row['channelLabel'] = __(Channels::label($key));
                }
                unset($row);
                $props['channels'] = $channels['channels'];
                $props['whatGrew'] = $channels['grew'];
                $byKey = array_column($channels['channels'], 'count', 'key');
                $props['worth'] = (new AiShare)($site, $period, (int) $byKey[Channels::AI], array_sum($byKey));
                break;
            case 'pages':
                $rows = $this->trends->enrich($site, $period, $dimension, $rows);
                break;
            case 'events':
                $rows = $this->trends->enrich($site, $period, 'event', $rows, RowTrends::SERIES_ROWS, 'custom_events');
                $props['events'] = $this->events($site, $period, $report, $dimensionReport, $rows);
                break;
            case 'countries':
                $rows = $this->trends->enrich($site, $period, 'country', $rows, self::COUNTRY_SERIES);
                $geo = $this->countries->report($site, $period, $rows);
                $props['continents'] = $geo['continents'];
                $props['regionShare'] = $geo['regionShare'];
                $props['regionSeries'] = $geo['regionSeries'];
                $props['countryDetail'] = $geo['detail'];
                $props['worth'] = (new DominantRegion)($site, $period, $geo['regions']);
                break;
            case 'campaigns':
                $campaigns = $this->campaigns->report($site, $period, $report);
                $props['campaigns'] = $campaigns;
                $props['worth'] = (new BestCampaign)($site, $period, $campaigns['rows'], $campaigns['primaryGoal']);
                break;
        }
        $props['dimensionReport'] = ['data' => $rows] + $dimensionReport;

        return $props;
    }

    /**
     * The daily events of the three biggest names and of all the others, and the events per session. Events do not
     * carry a session in the statistics, so there is no per-event session count.
     *
     * @param  list<array<string, mixed>>  $rows  the events of the report, enriched, biggest first
     * @return array<string, mixed>
     */
    private function events(Website $site, array $period, array $report, array $dimensionReport, array $rows): array
    {
        $days = $this->trends->days($period);
        $top = array_slice($rows, 0, 3);
        $series = [];
        $rest = array_column($dimensionReport['series'], 'custom_events');
        foreach ($top as $row) {
            $counts = $row['series'] ?? array_fill(0, count($days), 0);
            $series[] = ['key' => $row['value'], 'label' => $row['value'], 'data' => array_map(fn (string $date, int $count): array => ['date' => $date, 'count' => $count], $days, $counts)];
            foreach ($counts as $day => $count) {
                $rest[$day] -= $count;
            }
        }
        if ($dimensionReport['distinct_values'] > count($top) && array_sum($rest) > 0) {
            $series[] = ['key' => 'other', 'label' => __('Other'), 'data' => array_map(fn (string $date, int $count): array => ['date' => $date, 'count' => max(0, $count)], $days, $rest)];
        }
        $sessions = $report['totals']['sessions'];
        $perSession = $sessions ? round($report['totals']['custom_events'] / $sessions, 2) : null;
        $comparison = RowTrends::compares($period) ? $this->trends->comparison($site, $period) : null;
        $before = ($comparison['totals']['sessions'] ?? null) ? round($comparison['totals']['custom_events'] / $comparison['totals']['sessions'], 2) : null;
        $verdict = $this->trends->verdict($site, $period, 'sessions');

        return [
            'stack' => ['series' => $series, 'legend' => array_map(fn (array $one): array => ['key' => $one['key'], 'label' => $one['label']], $series)],
            'names' => $dimensionReport['distinct_values'],
            'perSession' => ['value' => $perSession, 'previous' => $before, 'change' => $verdict['percent_allowed'] && $perSession !== null && $before ? (int) round(($perSession - $before) / $before * 100) : null],
        ];
    }

    /**
     * The blocks of the home and of the traffic screen: top pages (and sources) with their change, pages per session,
     * the gap with the previous period, weekdays and hours.
     *
     * @param  list<array<string, mixed>>  $series
     * @return array<string, mixed>
     */
    public function traffic(Website $site, array $period, array $report, array $series, bool $withSources = false): array
    {
        return $this->cache()->remember($site, 'traffic', [$period, $withSources], fn (): array => $this->computeTraffic($site, $period, $report, $series, $withSources));
    }

    private function computeTraffic(Website $site, array $period, array $report, array $series, bool $withSources): array
    {
        $props = ['days' => $this->trends->days($period), 'rowChange' => $this->trends->verdict($site, $period)];
        $props['topPages'] = $this->trends->enrich($site, $period, 'path', array_slice($this->reports->dimensions($site, $period, 'path'), 0, self::TOP_ROWS));
        if ($withSources) {
            $props['topSources'] = $this->trends->enrich($site, $period, 'source', array_slice($this->reports->dimensions($site, $period, 'source'), 0, self::TOP_ROWS));
        }
        $props += $this->traffic->props($site, $period, $report, $series);
        $props['bounce'] = app(BounceReports::class)->report($site, $period);
        $props['visitors'] = app(VisitorReports::class)->report($site, $period);
        if ($withSources) {
            $props['worth'] = (new DaysAhead)($site, $period, $props['gap']);
        }

        return $props;
    }

    /**
     * The channels of the home and its insight.
     *
     * @param  list<array<string, mixed>>  $sources  the sources of the period (all of them)
     * @return array<string, mixed>
     */
    public function home(Website $site, array $period, array $sources): array
    {
        return $this->cache()->remember($site, 'homeBlocks', [$period, md5(json_encode($sources))], fn (): array => $this->computeHome($site, $period, $sources));
    }

    private function computeHome(Website $site, array $period, array $sources): array
    {
        $previousPeriod = $this->reports->previousPeriod($period, $site);
        $channels = $this->channels->report($site, $period, $previousPeriod);
        $worth = RowTrends::compares($period) ? (new GrowingSource)($site, $period, $previousPeriod, $sources, $this->reports->dimensions($site, $previousPeriod, 'source')) : null;

        return ['channels' => $channels['channels'], 'worth' => $worth];
    }

    /**
     * The goal entry of the goals page and the insight of the screen.
     *
     * @return array{trends: array<int, array<string, mixed>>, worth: array<string, mixed>|null}
     */
    public function goals(Website $site, array $period, GoalTrends $trends, ?array $primary): array
    {
        return $this->cache()->remember($site, 'goalBlocks', [$period, $primary], fn (): array => $this->computeGoals($site, $period, $trends, $primary));
    }

    private function computeGoals(Website $site, array $period, GoalTrends $trends, ?array $primary): array
    {
        $all = $trends->forList($site, $period);
        $first = $primary ? ($all[$primary['id']] ?? null) : null;

        return ['trends' => $all, 'worth' => (new MainGoal)($site, $period, $first ? $first + ['name' => $primary['name'], 'url' => route('sites.goals.show', [$site, $primary['id']], false)] : null)];
    }
}
