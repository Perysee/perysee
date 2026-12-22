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

use App\Analytics\Insights\FunnelChannelResolver;
use App\Analytics\Insights\FunnelChannels;
use App\Goals\PathMatcher;
use Illuminate\Support\Carbon;
use RuntimeException;

class FunnelEngine
{
    /** Device types of the breakdown; anything else is counted as unknown. */
    public const DEVICES = ['desktop', 'mobile', 'tablet', 'unknown'];

    /** Paths kept in the result of a journey report, most common first. */
    public const TOP_PATHS = 8;

    private ?FunnelChannelResolver $channels = null;

    public function consume(array &$state, array $events, array $payload): void
    {
        if ($events === []) {
            return;
        }
        usort($events, fn ($a, $b) => [$a['received_at'], $a['id']] <=> [$b['received_at'], $b['id']]);
        $start = $payload['kind'] === 'funnel' ? $payload['steps'][0] : $payload['start'];
        $entry = null;
        foreach ($events as $i => $event) {
            if ($this->matches($event, $start)) {
                $entry = $i;
                break;
            }
        }
        if ($entry === null) {
            return;
        }
        $first = $events[$entry];
        if ($first['received_at'] < $payload['from'] || $first['received_at'] >= $payload['to']) {
            return;
        }
        if (($payload['filters'] ?? []) !== [] && ! app(Filters::class)->matches((object) $first, $payload['filters'])) {
            return;
        }
        $state['entries'] = ($state['entries'] ?? 0) + 1;
        $at = Carbon::parse($payload['at'], 'UTC');
        $deadline = Carbon::parse($events[0]['received_at'], 'UTC')->addDay();
        $closed = $at->gte($deadline) || $at->gte(Carbon::parse(end($events)['received_at'], 'UTC')->addMinutes(30));
        if ($payload['kind'] === 'funnel') {
            $index = 1;
            $state['counts'][0] = ($state['counts'][0] ?? 0) + 1;
            foreach (array_slice($events, $entry + 1) as $event) {
                if (Carbon::parse($event['received_at'], 'UTC')->gt($deadline)) {
                    break;
                }
                if (isset($payload['steps'][$index]) && $this->matches($event, $payload['steps'][$index])) {
                    $state['counts'][$index] = ($state['counts'][$index] ?? 0) + 1;
                    $index++;
                }
            }
            $completed = $index >= count($payload['steps']);
            if (! $completed) {
                $key = $closed ? 'abandoned' : 'pending';
                $state[$key][$index - 1] = ($state[$key][$index - 1] ?? 0) + 1;
            }
            $this->tally($state, $first, $payload, $completed, ! $completed && ! $closed);
        } else {
            $actions = array_slice(array_values(array_filter(array_slice($events, $entry), fn ($event) => Carbon::parse($event['received_at'], 'UTC')->lte($deadline))), 0, 9);
            $path = array_map(fn ($event) => $event['event_type'] === 1 ? $event['path'] : 'Event: '.$event['event_name'], array_slice($actions, 0, 8));
            $path[] = count($actions) > 8 ? ':limit' : ($closed ? ':exit' : ':pending');
            $key = json_encode($path, JSON_THROW_ON_ERROR);
            $state['paths'][$key] = ($state['paths'][$key] ?? 0) + 1;
            if (count($state['paths']) > 25000) {
                throw new RuntimeException('Too many distinct paths. Choose a shorter period or narrower segment.');
            }
        }
    }

    /**
     * Counts the entry of a session by its entry day (site time zone), channel and device type, in the same pass
     * as the steps. Each cell is [entries, conversions, pending].
     */
    private function tally(array &$state, array $first, array $payload, bool $completed, bool $pending): void
    {
        $zone = $payload['timezone'] ?? 'UTC';
        $day = Carbon::parse($first['received_at'], 'UTC')->setTimezone($zone)->toDateString();
        $values = app(Filters::class)->values((object) ($first + ['dimensions_available' => false, 'geo_available' => false, 'source_value' => null, 'referrer_host' => null, 'device_type' => null, 'device_brand' => null, 'browser_name' => null, 'country_code' => null, 'utm_campaign' => null, 'utm_source' => null, 'utm_medium' => null, 'event_name' => null]));
        $cells = [['daily', $day]];
        if ($values['source'] !== null) {
            $this->channels ??= FunnelChannels::resolver();
            $cells[] = ['channels', $this->channels->channelOf((string) $values['source'])];
        }
        $device = in_array($values['device'], self::DEVICES, true) ? $values['device'] : 'unknown';
        $cells[] = ['devices', $device];
        foreach ($cells as [$group, $key]) {
            $cell = $state[$group][$key] ?? [0, 0, 0];
            $state[$group][$key] = [$cell[0] + 1, $cell[1] + ($completed ? 1 : 0), $cell[2] + ($pending ? 1 : 0)];
        }
    }

    private function matches(array $event, array $step): bool
    {
        // A step without "match" (any journey start, any funnel step before 0.14.0) compares the path exactly.
        return $step['type'] === 'path' ? $event['event_type'] === 1 && PathMatcher::matches($step['match'] ?? 'exact', $step['value'], (string) $event['path']) : $event['event_type'] === 2 && $event['event_name'] === $step['value'];
    }

    public function finish(array $state, array $payload): array
    {
        $entries = $state['entries'] ?? 0;
        $nodes = $links = $steps = [];
        if ($payload['kind'] === 'funnel') {
            foreach ($payload['steps'] as $i => $step) {
                $count = $state['counts'][$i] ?? 0;
                $previous = $i === 0 ? $entries : ($state['counts'][$i - 1] ?? 0);
                $label = $step['label'] ?? ($step['type'] === 'event' ? 'Event: ' : (($step['match'] ?? 'exact') === 'prefix' ? 'Starts with ' : '')).$step['value'];
                $steps[] = ['label' => $label, 'count' => $count, 'rate' => $previous ? round(100 * $count / $previous, 2) : null, 'abandoned' => $state['abandoned'][$i] ?? 0, 'pending' => $state['pending'][$i] ?? 0];
                $nodes[] = ['name' => 'step:'.$i, 'label' => $label, 'depth' => $i, 'value' => $count, 'kind' => 'step'];
                if ($i > 0 && $count > 0) {
                    $links[] = ['source' => 'step:'.($i - 1), 'target' => 'step:'.$i, 'value' => $count];
                }
                foreach (['abandoned' => 'Abandoned', 'pending' => 'In progress'] as $key => $text) {
                    $value = $state[$key][$i] ?? 0;
                    if ($value) {
                        $nodes[] = ['name' => $key.':'.$i, 'label' => $text, 'depth' => $i + 1, 'value' => $value, 'kind' => $key];
                        $links[] = ['source' => 'step:'.$i, 'target' => $key.':'.$i, 'value' => $value];
                    }
                }
            }
            $conversions = $state['counts'][count($payload['steps']) - 1] ?? 0;
            $pending = array_sum($state['pending'] ?? []);

            $lost = [];
            foreach ($steps as $i => $step) {
                $lost[] = ['label' => $step['label'], 'lost' => $step['abandoned']];
            }
            $rate = $entries > $pending ? round(100 * $conversions / ($entries - $pending), 2) : null;

            return ['entries' => $entries, 'conversions' => $conversions, 'pending' => $pending, 'conversion_rate' => $rate, 'steps' => $steps, 'nodes' => $nodes, 'links' => $links,
                'entered' => $entries, 'completed' => $conversions, 'lost_per_step' => $lost,
                'daily' => ['average' => $rate, 'series' => $this->dailySeries($state['daily'] ?? [], $payload)],
                'by_channel' => $this->breakdown($state['channels'] ?? [], FunnelChannelResolver::CHANNELS, fn (string $key): string => __($key)),
                'by_device' => $this->breakdown($state['devices'] ?? [], self::DEVICES, fn (string $key): string => __(ucfirst($key)))];
        }
        $paths = [];
        foreach ($state['paths'] ?? [] as $path => $count) {
            $paths[] = ['path' => json_decode($path, true, flags: JSON_THROW_ON_ERROR), 'count' => $count];
        }
        $label = $payload['start']['value'];
        $nodes[] = ['name' => 'root', 'label' => $label, 'depth' => 0, 'value' => $entries, 'kind' => 'step'];
        $visit = function (array $paths, string $parent, int $depth) use (&$visit, &$nodes, &$links): void {
            $groups = [];
            foreach ($paths as $row) {
                $key = $row['path'][$depth] ?? ':exit';
                $groups[$key][] = $row;
            }
            uasort($groups, fn ($a, $b) => array_sum(array_column($b, 'count')) <=> array_sum(array_column($a, 'count')));
            $kept = 0;
            $other = 0;
            foreach ($groups as $action => $rows) {
                $count = array_sum(array_column($rows, 'count'));
                $terminal = str_starts_with($action, ':');
                if (! $terminal && ($kept++ >= 5 || count($nodes) >= 240)) {
                    $other += $count;

                    continue;
                }
                $name = $parent.':'.substr(hash('sha256', $action), 0, 12);
                $text = match ($action) {
                    ':exit' => 'Exited', ':pending' => 'In progress', ':limit' => 'Depth limit', default => $action
                };
                $nodes[] = ['name' => $name, 'label' => $text, 'depth' => $depth, 'value' => $count, 'kind' => $terminal ? substr($action, 1) : 'step'];
                $links[] = ['source' => $parent, 'target' => $name, 'value' => $count];
                if (! $terminal && $depth < 8) {
                    $visit($rows, $name, $depth + 1);
                }
            }
            if ($other > 0) {
                $name = $parent.':other';
                $nodes[] = ['name' => $name, 'label' => 'Other', 'depth' => $depth, 'value' => $other, 'kind' => 'other'];
                $links[] = ['source' => $parent, 'target' => $name, 'value' => $other];
            }
        };
        $visit($paths, 'root', 1);

        return ['entries' => $entries, 'steps' => [], 'nodes' => $nodes, 'links' => $links, 'paths' => $this->topPaths($paths, $entries), 'limit_sessions' => array_sum(array_map(fn (array $row): int => end($row['path']) === ':limit' ? $row['count'] : 0, $paths))];
    }

    private function rate(int $entries, int $conversions, int $pending): ?float
    {
        return $entries > $pending ? round(100 * $conversions / ($entries - $pending), 2) : null;
    }

    /**
     * One point per local day of the period, in order, also for days without entry. A day is the day the session entered the funnel.
     *
     * @param  array<string, array{int, int, int}>  $days
     * @return list<array{date: string, entries: int, conversions: int, rate: float|null}>
     */
    private function dailySeries(array $days, array $payload): array
    {
        $zone = $payload['timezone'] ?? 'UTC';
        $day = Carbon::parse($payload['from'], 'UTC')->setTimezone($zone)->startOfDay();
        $end = Carbon::parse($payload['to'], 'UTC')->setTimezone($zone);
        $series = [];
        for ($i = 0; $day->lt($end) && $i < 1100; $i++, $day->addDay()) {
            [$entries, $conversions, $pending] = $days[$day->toDateString()] ?? [0, 0, 0];
            $series[] = ['date' => $day->toDateString(), 'entries' => $entries, 'conversions' => $conversions, 'rate' => $this->rate($entries, $conversions, $pending)];
        }

        return $series;
    }

    /**
     * @param  array<string, array{int, int, int}>  $cells
     * @param  list<string>  $order
     * @return list<array{key: string, label: string, entries: int, conversions: int, rate: float|null}>
     */
    private function breakdown(array $cells, array $order, callable $label): array
    {
        $rows = [];
        foreach ($order as $key) {
            if (! isset($cells[$key]) || $cells[$key][0] === 0) {
                continue;
            }
            [$entries, $conversions, $pending] = $cells[$key];
            $rows[] = ['key' => $key, 'label' => $label($key), 'entries' => $entries, 'conversions' => $conversions, 'rate' => $this->rate($entries, $conversions, $pending)];
        }

        return $rows;
    }

    /**
     * The most common full paths, longest path first among equals. A path ends with the action it stops at: the
     * end is "left" (the session stopped), "in_progress" (still open) or "limit" (more than eight actions).
     *
     * @param  list<array{path: list<string>, count: int}>  $paths
     * @return list<array{labels: list<string>, steps: list<array{type: string, value: string}>, end: string, count: int, share: float}>
     */
    private function topPaths(array $paths, int $entries): array
    {
        usort($paths, fn (array $a, array $b): int => [$b['count'], count($b['path'])] <=> [$a['count'], count($a['path'])]);
        $top = [];
        foreach (array_slice($paths, 0, self::TOP_PATHS) as $row) {
            $marker = (string) array_pop($row['path']);
            $steps = array_map(fn (string $action): array => str_starts_with($action, 'Event: ') ? ['type' => 'event', 'value' => substr($action, 7)] : ['type' => 'path', 'value' => $action], $row['path']);
            $labels = array_map(fn (array $step): string => $step['value'], $steps);
            $end = match ($marker) {
                ':exit' => 'left', ':pending' => 'in_progress', default => 'limit'
            };
            $labels[] = match ($end) {
                'left' => __('Left'), 'in_progress' => __('In progress'), default => __('Depth limit')
            };
            $top[] = ['labels' => $labels, 'steps' => $steps, 'end' => $end, 'count' => $row['count'], 'share' => $entries ? round(100 * $row['count'] / $entries, 1) : 0.0];
        }

        return $top;
    }
}
