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
 * The JavaScript errors of a site, one line per message and place in the code. Reads the daily counters only.
 */
class JsErrorReports
{
    public const ROWS = 50;

    public function __construct(private readonly DailyTotals $totals) {}

    public static function hash(string $message, string $source): string
    {
        return hash('sha256', $message."\n".$source);
    }

    /**
     * Hides an error from the list until it happens again: after that day, or once more that very day.
     */
    public function resolve(Website $site, string $hash): void
    {
        $today = now($site->timezone)->toDateString();
        $count = DB::table('stats_js_error_daily')->where('website_id', $site->id)->where('stat_date', $today)->select('message', 'source', 'metric_count')->get()
            ->filter(fn (object $row): bool => self::hash($row->message, $row->source) === $hash)->sum('metric_count');
        DB::table('js_error_states')->updateOrInsert(['website_id' => $site->id, 'error_hash' => $hash], ['resolved_on' => $today, 'resolved_count' => (int) $count]);
    }

    /**
     * @return array{total: int, previous: int, series: list<array{date: string, count: int}>, rows: list<array<string, mixed>>, limit: int}
     */
    public function report(Website $site, array $period): array
    {
        $query = fn (): Builder => DB::table('stats_js_error_daily')->where('website_id', $site->id)->whereBetween('stat_date', [$period['from'], $period['to']]);
        $errors = $query()->select('message', 'source')->selectRaw('SUM(metric_count) AS total, MIN(stat_date) AS first_day, MAX(stat_date) AS last_day')->groupBy('message', 'source')
            ->orderByDesc(DB::raw('SUM(metric_count)'))->orderBy('message')->limit(self::ROWS)->get();
        // The pages and browsers of the listed errors, read once: the rows of a period are bounded per day.
        $details = [];
        // Seen before the period, and resolved: both read for the listed errors only.
        $known = $errors->isEmpty() ? collect() : DB::table('stats_js_error_daily')->where('website_id', $site->id)->where('stat_date', '<', $period['from'])
            ->whereIn('message', $errors->pluck('message'))->select('message', 'source')->distinct()->get()->mapWithKeys(fn (object $row): array => [self::hash($row->message, $row->source) => true]);
        $resolved = $errors->isEmpty() ? collect() : DB::table('js_error_states')->where('website_id', $site->id)->get()->keyBy('error_hash');
        $since = $resolved->isEmpty() ? collect() : DB::table('stats_js_error_daily')->where('website_id', $site->id)->where('stat_date', '>=', substr((string) $resolved->min('resolved_on'), 0, 10))
            ->whereIn('message', $errors->pluck('message'))->select('message', 'source', 'stat_date')->selectRaw('SUM(metric_count) AS total')->groupBy('message', 'source', 'stat_date')->get()
            ->groupBy(fn (object $row): string => self::hash($row->message, $row->source));
        if ($errors->isNotEmpty()) {
            foreach ($query()->whereIn('message', $errors->pluck('message'))->select('message', 'source', 'path', 'browser')->selectRaw('SUM(metric_count) AS total')->groupBy('message', 'source', 'path', 'browser')->orderByDesc(DB::raw('SUM(metric_count)'))->orderBy('path')->get() as $row) {
                $key = $row->message."\n".$row->source;
                $details[$key]['pages'][$row->path] = ($details[$key]['pages'][$row->path] ?? 0) + (int) $row->total;
                if ($row->browser !== '') {
                    $details[$key]['browsers'][$row->browser] = ($details[$key]['browsers'][$row->browser] ?? 0) + (int) $row->total;
                }
            }
        }
        $rows = $errors->map(function (object $error) use ($details, $known, $resolved, $since): array {
            $detail = $details[$error->message."\n".$error->source] ?? [];
            $pages = $detail['pages'] ?? [];
            arsort($pages);
            $browserCounts = $detail['browsers'] ?? [];
            arsort($browserCounts);
            $browsers = array_keys($browserCounts);
            sort($browsers);
            $hash = self::hash($error->message, $error->source);
            $state = $resolved->get($hash);
            $again = $state && ($since->get($hash) ?? collect())->contains(function (object $row) use ($state): bool {
                $day = substr((string) $row->stat_date, 0, 10);
                $on = substr((string) $state->resolved_on, 0, 10);

                return $day > $on || ($day === $on && (int) $row->total > (int) $state->resolved_count);
            });

            return ['message' => $error->message, 'source' => $error->source, 'count' => (int) $error->total, 'first' => substr((string) $error->first_day, 0, 10), 'last' => substr((string) $error->last_day, 0, 10), 'page' => (string) (array_key_first($pages) ?? ''), 'pages' => count($pages), 'browsers' => $browsers,
                'hash' => $hash, 'new' => ! $known->has($hash), 'resolved' => $state !== null && ! $again,
                'pageCounts' => array_map(fn (int|string $path, int $count): array => ['path' => (string) $path, 'count' => $count], array_keys($pages), array_values($pages)),
                'browserCounts' => array_map(fn (string $name, int $count): array => ['browser' => $name, 'count' => $count], array_keys($browserCounts), array_values($browserCounts))];
        })->all();

        return $this->totals->of('stats_js_error_daily', $site, $period) + ['rows' => $rows, 'limit' => self::ROWS];
    }
}
