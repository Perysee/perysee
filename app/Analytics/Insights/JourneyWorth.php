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

namespace App\Analytics\Insights;

use App\Funnels\FunnelDefinition;
use App\Models\Website;

/**
 * "Worth knowing" of a journey report: the share of sessions that reach the most reached target, and the two
 * routes that lead there. The target is the most reached event; without events, the most reached page after
 * the first step. A fixed rule over the paths of the report, nothing else.
 */
class JourneyWorth
{
    /** Sessions that must start the journey before anything is said. */
    public const MIN_ENTRIES = 50;

    /** Sessions that must reach the target for it to count. */
    public const MIN_REACHED = 20;

    private const EVENT = 'Event: ';

    /**
     * @param  array<string, mixed>  $payload  the report request
     * @param  array<string, int>  $paths  JSON-encoded action lists (the last item is the end marker) and their session counts
     * @return array<string, mixed>|null
     */
    public function for(Website $site, array $payload, int $entries, array $paths): ?array
    {
        if ($entries < self::MIN_ENTRIES) {
            return null;
        }
        $rows = [];
        foreach ($paths as $json => $count) {
            $actions = json_decode((string) $json, true) ?: [];
            array_pop($actions);
            $rows[] = ['actions' => $actions, 'count' => $count];
        }
        $target = $this->target($rows);
        if ($target === null || $target['reached'] < self::MIN_REACHED) {
            return null;
        }
        $routes = [];
        foreach ($rows as $row) {
            $at = array_search($target['action'], $row['actions'], true);
            if ($at !== false && $at >= $target['from']) {
                $route = array_slice($row['actions'], 0, $at + 1);
                $routes[json_encode($route)] = ($routes[json_encode($route)] ?? 0) + $row['count'];
            }
        }
        arsort($routes);
        $routes = array_map(fn (string $json, int $count): array => ['route' => json_decode($json, true), 'count' => $count], array_keys(array_slice($routes, 0, 2, true)), array_slice($routes, 0, 2, true));
        $name = $this->name($target['action']);
        $percent = (int) round(100 * $target['reached'] / $entries);
        if (count($routes) === 2) {
            $first = ['key' => 'a', 'label' => $this->routeLabel($routes[0]['route'], null)];
            $second = ['key' => 'b', 'label' => $this->routeLabel($routes[1]['route'], $routes[0]['route'])];
            $series = [$first + ['value' => $routes[0]['count']], $second + ['value' => $routes[1]['count']]];
        } else {
            $first = ['key' => 'a', 'label' => __('Reached :target', ['target' => $name])];
            $second = ['key' => 'b', 'label' => __('Did not reach it')];
            $series = [$first + ['value' => $target['reached']], $second + ['value' => $entries - $target['reached']]];
        }

        return [
            'key' => 'journey-reach',
            'title' => __(':percent % reach :target', ['percent' => $percent, 'target' => $name]),
            'body' => __(':count of :entries sessions that start here get to :target.', ['count' => number_format($target['reached']), 'entries' => number_format($entries), 'target' => $name]),
            'chart' => ['type' => 'split', 'series' => $series, 'legend' => array_map(fn (array $item): array => ['key' => $item['key'], 'label' => $item['label']], $series)],
            'action' => ['label' => __('Turn this path into a funnel'), 'url' => $this->funnelUrl($site, $routes[0]['route'] ?? [$payload['start']['value'], $target['action']])],
        ];
    }

    /** @return array{action: string, reached: int, from: int}|null */
    private function target(array $rows): ?array
    {
        foreach ([[true, 1], [false, 2]] as [$events, $from]) {
            $reach = [];
            foreach ($rows as $row) {
                foreach (array_unique(array_slice($row['actions'], $from)) as $action) {
                    if (str_starts_with($action, self::EVENT) === $events && $action !== ($row['actions'][0] ?? null)) {
                        $reach[$action] = ($reach[$action] ?? 0) + $row['count'];
                    }
                }
            }
            if ($reach !== []) {
                uksort($reach, fn (string $a, string $b): int => [$reach[$b], $a] <=> [$reach[$a], $b]);
                $action = array_key_first($reach);

                return ['action' => $action, 'reached' => $reach[$action], 'from' => $from];
            }
        }

        return null;
    }

    private function name(string $action): string
    {
        return str_starts_with($action, self::EVENT) ? substr($action, strlen(self::EVENT)) : $action;
    }

    /** @param  list<string>  $route */
    private function routeLabel(array $route, ?array $other): string
    {
        $before = $route[count($route) - 2];
        if ($other === null) {
            return count($route) <= 3 ? __('Straight from :step', ['step' => $this->name($before)]) : __('Through :step', ['step' => $this->name($before)]);
        }
        foreach (array_slice($route, 1, -1) as $action) {
            if (! in_array($action, $other, true)) {
                return __('Through :step', ['step' => $this->name($action)]);
            }
        }

        return count($route) <= 3 ? __('Straight from :step', ['step' => $this->name($before)]) : __('Through :step', ['step' => $this->name($before)]);
    }

    /** The funnel form, pre-filled with the route (at most eight steps: the first one and the last ones). */
    private function funnelUrl(Website $site, array $route): string
    {
        $steps = [];
        foreach ($route as $action) {
            $step = str_starts_with($action, self::EVENT) ? ['type' => 'event', 'value' => substr($action, strlen(self::EVENT))] : ['type' => 'path', 'value' => $action];
            if ($steps === [] || end($steps) !== $step) {
                $steps[] = $step;
            }
        }
        if (count($steps) > FunnelDefinition::MAX_STEPS) {
            $steps = [$steps[0], ...array_slice($steps, -(FunnelDefinition::MAX_STEPS - 1))];
        }
        $name = mb_substr($this->name($steps[0]['value']).' → '.$this->name(end($steps)['value']), 0, 120);

        return JourneyLinks::to($site, 'sites.funnels.index', ['name' => $name, 'steps' => $steps]);
    }
}
