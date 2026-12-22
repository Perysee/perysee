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
use Illuminate\Support\Facades\DB;

/**
 * The tagged campaigns of a period. A campaign is a `utm_campaign`; a row groups every (source, medium) it was tagged
 * with. Views are the pageviews that carried the tags, sessions come from the cross-filtered statistics, and the
 * conversions are those of the first active goal of the site (by name, like the home), null when it has none.
 */
class CampaignReports
{
    public const ROWS = 100;

    public function __construct(private RowTrends $trends, private GoalReports $goals, private SegmentReports $segments, private Reports $reports) {}

    /**
     * @return array{rows: list<array<string, mixed>>, total: int, primaryGoal: array{id: int, name: string}|null, mediums: list<array<string, mixed>>, sessionsAvailable: bool}
     */
    public function report(Website $site, array $period, array $report): array
    {
        $compares = RowTrends::compares($period);
        $days = $this->trends->days($period);
        $index = array_flip($days);
        $sessionsAvailable = $site->tracking_mode === 'sessions' && ($report['availability']['sessions'] ?? 'unavailable') !== 'unavailable';
        $goal = $this->primaryGoal($site);
        $allowed = $this->trends->verdict($site, $period)['percent_allowed'];

        $groups = [];
        $mediums = [];
        foreach ($this->trends->stream($site, $period, 'campaign') as [$json, $date, $count]) {
            $name = $this->parse($json);
            $group = &$groups[$name['key']];
            $group ??= ['campaign' => $name['campaign'], 'label' => $name['campaign'] ?? __('(not set)'), 'sources' => [], 'mediums' => [], 'views' => 0, 'previous' => 0, 'series' => array_fill(0, count($days), 0), 'values' => []];
            $group['views'] += $count;
            $group['series'][$index[$date] ?? 0] += $count;
            $group['mediums'][$name['medium'] ?? ''] = ($group['mediums'][$name['medium'] ?? ''] ?? 0) + $count;
            if ($name['source'] !== null && ! in_array($name['source'], $group['sources'], true)) {
                $group['sources'][] = $name['source'];
            }
            $group['values'][$json] = true;
            $mediums[$name['medium'] ?? ''] = ['current' => ($mediums[$name['medium'] ?? '']['current'] ?? 0) + $count, 'previous' => $mediums[$name['medium'] ?? '']['previous'] ?? 0];
            unset($group);
        }
        $previousViews = $compares ? $this->trends->totals($site, $this->reports->previousPeriod($period, $site), 'campaign') : [];
        foreach ($previousViews as $json => $count) {
            $name = $this->parse($json);
            if (isset($groups[$name['key']])) {
                $groups[$name['key']]['previous'] += $count;
            }
            $mediums[$name['medium'] ?? ''] = ['current' => $mediums[$name['medium'] ?? '']['current'] ?? 0, 'previous' => ($mediums[$name['medium'] ?? '']['previous'] ?? 0) + $count];
        }
        $sessions = $sessionsAvailable ? $this->sessions($site, $period) : [];
        $conversions = $goal && $site->tracking_mode === 'sessions' ? $this->conversions($site, $period, $goal['id']) : [];

        $rows = [];
        foreach ($groups as $group) {
            $values = array_keys($group['values']);
            sort($group['sources']);
            arsort($group['mediums']);
            $medium = array_key_first($group['mediums']);
            $rows[] = [
                'campaign' => $group['campaign'], 'label' => (string) $group['label'], 'sources' => $group['sources'],
                'medium' => $medium === '' ? null : $medium, 'views' => $group['views'], 'previous' => $compares ? $group['previous'] : null,
                'sessions' => $sessionsAvailable ? array_sum(array_map(fn (string $json): int => $sessions[$json] ?? 0, $values)) : null,
                'change' => $allowed ? RowTrends::percent($group['views'], $group['previous']) : null,
                'series' => $group['series'],
                'goalConversions' => $goal && $site->tracking_mode === 'sessions' ? array_sum(array_map(fn (string $json): int => $conversions[$json] ?? 0, $values)) : null,
                'values' => $values,
            ];
        }
        usort($rows, fn (array $a, array $b): int => [$b['views'], $a['label']] <=> [$a['views'], $b['label']]);
        $total = count($rows);

        uasort($mediums, fn (array $a, array $b): int => $b['current'] <=> $a['current']);
        $byMedium = [];
        foreach ($mediums as $medium => $counts) {
            if ($counts['current'] > 0) {
                $byMedium[] = ['medium' => $medium === '' ? null : (string) $medium, 'count' => $counts['current'], 'previous' => $compares ? $counts['previous'] : null, 'change' => $allowed ? RowTrends::percent($counts['current'], $counts['previous']) : null];
            }
        }

        return ['rows' => array_slice($rows, 0, self::ROWS), 'total' => $total, 'primaryGoal' => $goal, 'mediums' => $byMedium, 'sessionsAvailable' => $sessionsAvailable];
    }

    /** @return array{key: string, campaign: string|null, source: string|null, medium: string|null} */
    private function parse(string $json): array
    {
        $data = json_decode($json, true);
        $data = is_array($data) ? $data : [];
        $pick = fn (string $field): ?string => isset($data[$field]) && trim((string) $data[$field]) !== '' ? (string) $data[$field] : null;

        return ['key' => (string) ($pick('campaign') ?? "\0"), 'campaign' => $pick('campaign'), 'source' => $pick('source'), 'medium' => $pick('medium')];
    }

    /** The first active goal by name: the one the home shows. @return array{id: int, name: string}|null */
    public function primaryGoal(Website $site): ?array
    {
        $goal = DB::table('goals')->where('website_id', $site->id)->whereNull('archived_at')->orderBy('name')->first(['id', 'name']);

        return $goal ? ['id' => (int) $goal->id, 'name' => $goal->name] : null;
    }

    /** @return array<string, int> sessions by campaign value */
    private function sessions(Website $site, array $period): array
    {
        return $this->segments->query($site, $period)->whereNotNull('campaign')->groupBy('campaign')->selectRaw('campaign, SUM(sessions) AS sessions')->pluck('sessions', 'campaign')->map(fn ($count): int => (int) $count)->all();
    }

    /** @return array<string, int> conversions of the goal (its current version) by campaign value */
    private function conversions(Website $site, array $period, int $goal): array
    {
        $definition = $this->goals->definition($site, $goal);
        $version = $definition ? $this->goals->version($definition) : null;
        if (! $version) {
            return [];
        }

        return $this->goals->query($site, $goal, (int) $version->version, $period)->whereNotNull('campaign')->groupBy('campaign')->selectRaw('campaign, SUM(conversions) AS conversions')->pluck('conversions', 'campaign')->map(fn ($count): int => (int) $count)->all();
    }
}
