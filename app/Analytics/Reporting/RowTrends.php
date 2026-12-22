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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The counts of the values of one dimension (a page, a source, a country, a campaign, an event) over a period, in
 * grouped reads of the consolidated statistics: totals per value, one daily series per value, and the percentage
 * against the previous period. Never one query per row, never a read of `events`.
 *
 * Without filters the daily dimension table is read (long history); with filters the cross-filtered table is, like
 * every other report of the screen.
 */
class RowTrends
{
    /** Rows of a report that receive a daily series: a table of 100 rows by 365 days is not a payload. */
    public const SERIES_ROWS = 50;

    public function __construct(private DimensionReports $dimensions, private SegmentReports $segments, private Reports $reports) {}

    /** The local dates of a period, as the daily series are keyed. @return list<string> */
    public function days(array $period): array
    {
        $days = [];
        for ($day = Carbon::parse($period['from']); $day->toDateString() <= $period['to']; $day->addDay()) {
            $days[] = $day->toDateString();
        }

        return $days;
    }

    private ?object $memoRequest = null;

    /** @var array<string, array<string, mixed>> */
    private array $comparisons = [];

    /**
     * The comparison with the previous period (totals, series, verdicts), computed once per request and page.
     *
     * @return array<string, mixed>
     */
    public function comparison(Website $site, array $period): array
    {
        return $this->comparisons[$this->memoKey($site, $period)] ??= $this->reports->comparison($site, $period);
    }

    /** Hands over the comparison a controller has already computed for the page. */
    public function seed(Website $site, array $period, array $comparison): void
    {
        $this->comparisons[$this->memoKey($site, $period)] = $comparison;
    }

    private function memoKey(Website $site, array $period): string
    {
        $request = app('request');
        if ($this->memoRequest !== $request) {
            $this->memoRequest = $request;
            $this->comparisons = [];
        }

        return $site->id.'|'.md5(json_encode([$period['from'], $period['to'], $period['filters'] ?? [], $period['source_group'] ?? null, $period['provider'] ?? null]));
    }

    /** Whether the period asks for the comparison (`compare=previous`): without it nothing reads the previous period. */
    public static function compares(array $period): bool
    {
        return ($period['compare'] ?? null) === 'previous';
    }

    /** The relative change in whole percent, or null when there is nothing to compare with. */
    public static function percent(int $current, int $previous): ?int
    {
        return $previous > 0 ? (int) round(($current - $previous) / $previous * 100) : null;
    }

    /**
     * Whether a percentage may be shown for a metric (`pageviews`, `sessions` or `custom_events`), as the server decides
     * it for the comparison of the home. A period that includes today is shown as provisional, like the home does.
     *
     * @return array{percent_allowed: bool, reason: string|null, provisional: bool}
     */
    public function verdict(Website $site, array $period, string $metric = 'pageviews'): array
    {
        if (! self::compares($period)) {
            return ['percent_allowed' => false, 'reason' => 'no_comparison', 'provisional' => false];
        }
        $reliability = $this->comparison($site, $period)['reliability'][$metric] ?? ['percent_allowed' => false, 'reason' => 'unavailable'];
        $provisional = $reliability['reason'] === 'current_period';

        return ['percent_allowed' => $reliability['percent_allowed'] || $provisional, 'reason' => $reliability['reason'], 'provisional' => $provisional];
    }

    /**
     * The query of one dimension over a period, with the expression of its value and of its count.
     *
     * @return array{0: Builder, 1: string, 2: string}
     */
    private function source(Website $site, array $period, string $type, ?array $values): array
    {
        if (! empty($period['filters']) && ! in_array($type, DimensionReports::SESSION_DIMENSIONS, true)) {
            $metric = $type === 'event' ? 'custom_events' : 'pageviews';
            $query = $this->segments->query($site, $period)->whereNotNull($type)->where($metric, '>', 0);
            if ($values !== null) {
                $query->whereIn($type, $values);
            }

            return [$query, '`'.$type.'`', 'SUM('.$metric.')'];
        }
        $expression = $this->dimensions->dimensionExpression($type);
        $query = $this->dimensions->dimensionQuery($site, $period, $type, null);
        if ($values !== null) {
            $query->whereIn(DB::raw($expression), $values);
        }

        return [$query, $expression, 'SUM(metric_count)'];
    }

    /**
     * The count of each value (all of them, or the ones asked for).
     *
     * @param  list<string>|null  $values
     * @return array<string, int>
     */
    public function totals(Website $site, array $period, string $type, ?array $values = null): array
    {
        if ($values === []) {
            return [];
        }
        [$query, $value, $count] = $this->source($site, $period, $type, $values);
        $totals = [];
        foreach ($query->selectRaw($value.' AS value, '.$count.' AS count')->groupByRaw($value)->get() as $row) {
            $totals[(string) $row->value] = (int) $row->count;
        }

        return $totals;
    }

    /**
     * One count per local day for each of the values, in the order of days().
     *
     * @param  list<string>  $values
     * @return array<string, list<int>>
     */
    public function series(Website $site, array $period, string $type, array $values): array
    {
        $days = array_flip($this->days($period));
        $series = array_fill_keys($values, array_fill(0, count($days), 0));
        if ($values === []) {
            return $series;
        }
        foreach ($this->stream($site, $period, $type, $values) as [$value, $date, $count]) {
            if (isset($series[$value], $days[$date])) {
                $series[$value][$days[$date]] = $count;
            }
        }

        return $series;
    }

    /**
     * Every (value, day) count of a period, read through a cursor so that a long period does not sit in memory.
     *
     * @param  list<string>|null  $values
     * @return \Generator<int, array{0: string, 1: string, 2: int}>
     */
    public function stream(Website $site, array $period, string $type, ?array $values = null): \Generator
    {
        [$query, $value, $count] = $this->source($site, $period, $type, $values);
        foreach ($query->selectRaw($value.' AS value, stat_date, '.$count.' AS count')->groupByRaw($value.', stat_date')->cursor() as $row) {
            yield [(string) $row->value, (string) $row->stat_date, (int) $row->count];
        }
    }

    /**
     * The rows of a report with what they were in the previous period: `previous`, `change` (null when the verdict
     * withholds a percentage or the previous count is zero) and, for the first `$withSeries` rows, the daily `series`.
     *
     * @param  list<array<string, mixed>>  $rows  rows of `value` and `count`
     * @return list<array<string, mixed>>
     */
    public function enrich(Website $site, array $period, string $type, array $rows, int $withSeries = 0, string $metric = 'pageviews'): array
    {
        if ($rows === []) {
            return [];
        }
        $values = array_map(fn (array $row): string => (string) $row['value'], $rows);
        $before = self::compares($period) ? $this->totals($site, $this->reports->previousPeriod($period, $site), $type, $values) : null;
        $allowed = $this->verdict($site, $period, $metric)['percent_allowed'];
        $series = $withSeries > 0 ? $this->series($site, $period, $type, array_slice($values, 0, $withSeries)) : [];
        foreach ($rows as $index => &$row) {
            $previous = $before === null ? null : ($before[(string) $row['value']] ?? 0);
            $row['previous'] = $previous;
            $row['change'] = $allowed && $previous !== null ? self::percent((int) $row['count'], $previous) : null;
            if ($withSeries > 0) {
                $row['series'] = $series[(string) $row['value']] ?? null;
            }
        }

        return $rows;
    }
}
