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

use App\Analytics\Ingestion\Sources;
use App\Models\Website;

/**
 * The traffic of a period by channel (see Channels), and the sources that gained the most against the previous
 * period. One pass over the daily source counts of the period and one grouped read of the previous one.
 */
class ChannelReports
{
    /** Sources listed by "What grew". */
    public const GREW = 7;

    public function __construct(private RowTrends $trends) {}

    /**
     * @return array{
     *     channels: list<array{key: string, label: string, count: int, share: float, previous: int, change: int|null, series: list<array{date: string, count: int}>}>,
     *     grew: list<array{value: string, label: string, gain: int, count: int, previous: int, channel: string}>,
     *     current: array<string, int>, previous: array<string, int>, channelOf: array<string, string>
     * }
     */
    public function report(Website $site, array $period, ?array $previousPeriod = null): array
    {
        $previousPeriod ??= app(Reports::class)->previousPeriod($period, $site);
        $days = $this->trends->days($period);
        $compares = RowTrends::compares($period);
        $emailOnly = $this->emailSources($site, $period, $compares ? $previousPeriod : null);
        $previous = $compares ? $this->trends->totals($site, $previousPeriod, 'source') : [];
        $current = [];
        $daily = array_fill_keys(Channels::KEYS, array_fill_keys($days, 0));
        $channelOf = [];
        $classify = function (string $source) use (&$channelOf, $emailOnly): string {
            return $channelOf[$source] ??= Channels::classify($source, isset($emailOnly[strtolower(trim($source))]));
        };
        foreach ($this->trends->stream($site, $period, 'source') as [$source, $date, $count]) {
            $current[$source] = ($current[$source] ?? 0) + $count;
            $daily[$classify($source)][$date] = ($daily[$classify($source)][$date] ?? 0) + $count;
        }
        $before = array_fill_keys(Channels::KEYS, 0);
        foreach ($previous as $source => $count) {
            $before[$classify($source)] += $count;
        }
        $total = array_sum($current);
        $allowed = $this->trends->verdict($site, $period)['percent_allowed'];
        $channels = [];
        foreach (Channels::KEYS as $key) {
            $count = array_sum($daily[$key]);
            $series = [];
            foreach ($daily[$key] as $date => $value) {
                $series[] = ['date' => $date, 'count' => $value];
            }
            $channels[] = ['key' => $key, 'label' => __(Channels::label($key)), 'count' => $count, 'share' => $total > 0 ? round($count / $total * 100, 1) : 0.0, 'previous' => $compares ? $before[$key] : null, 'change' => $allowed ? RowTrends::percent($count, $before[$key]) : null, 'series' => $series];
        }

        return ['channels' => $channels, 'grew' => $compares ? $this->grew($current, $previous, $classify) : [], 'current' => $current, 'previous' => $previous, 'channelOf' => $channelOf];
    }

    /**
     * @param  array<string, int>  $current
     * @param  array<string, int>  $previous
     * @return list<array{value: string, label: string, gain: int, count: int, previous: int, channel: string}>
     */
    private function grew(array $current, array $previous, callable $classify): array
    {
        $gains = [];
        foreach ($current as $source => $count) {
            $gain = $count - ($previous[$source] ?? 0);
            if ($gain > 0) {
                $gains[$source] = $gain;
            }
        }
        uksort($gains, fn (string $a, string $b): int => [$gains[$b], $a] <=> [$gains[$a], $b]);
        $rows = [];
        foreach (array_slice($gains, 0, self::GREW, true) as $source => $gain) {
            $rows[] = ['value' => (string) $source, 'label' => app(Sources::class)->describe((string) $source)['label'], 'gain' => $gain, 'count' => $current[$source], 'previous' => $previous[$source] ?? 0, 'channel' => $classify((string) $source)];
        }

        return $rows;
    }

    /**
     * The sources whose tagged campaigns, over both periods, all carry an e-mail medium.
     *
     * @return array<string, true>
     */
    private function emailSources(Website $site, array $period, ?array $previousPeriod): array
    {
        $mediums = [];
        foreach (array_filter([$period, $previousPeriod]) as $window) {
            foreach (array_keys($this->trends->totals($site, $window, 'campaign')) as $json) {
                $data = json_decode($json, true);
                $source = is_array($data) ? ($data['source'] ?? null) : null;
                if (is_string($source) && trim($source) !== '') {
                    $key = strtolower(trim($source));
                    $mediums[$key] = ($mediums[$key] ?? true) && Channels::isEmailMedium($data['medium'] ?? null);
                }
            }
        }

        return array_fill_keys(array_keys(array_filter($mediums)), true);
    }
}
