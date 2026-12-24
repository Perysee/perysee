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

    /**
     * @return array{total: int, rows: list<array<string, mixed>>, limit: int}
     */
    public function report(Website $site, array $period): array
    {
        $query = fn (): Builder => DB::table('stats_js_error_daily')->where('website_id', $site->id)->whereBetween('stat_date', [$period['from'], $period['to']]);
        $errors = $query()->select('message', 'source')->selectRaw('SUM(metric_count) AS total, MIN(stat_date) AS first_day, MAX(stat_date) AS last_day')->groupBy('message', 'source')
            ->orderByDesc(DB::raw('SUM(metric_count)'))->orderBy('message')->limit(self::ROWS)->get();
        // The pages and browsers of the listed errors, read once: the rows of a period are bounded per day.
        $details = [];
        if ($errors->isNotEmpty()) {
            foreach ($query()->whereIn('message', $errors->pluck('message'))->select('message', 'source', 'path', 'browser')->selectRaw('SUM(metric_count) AS total')->groupBy('message', 'source', 'path', 'browser')->orderByDesc(DB::raw('SUM(metric_count)'))->orderBy('path')->get() as $row) {
                $key = $row->message."\n".$row->source;
                $details[$key]['pages'][$row->path] = ($details[$key]['pages'][$row->path] ?? 0) + (int) $row->total;
                if ($row->browser !== '') {
                    $details[$key]['browsers'][$row->browser] = true;
                }
            }
        }
        $rows = $errors->map(function (object $error) use ($details): array {
            $detail = $details[$error->message."\n".$error->source] ?? [];
            $pages = $detail['pages'] ?? [];
            arsort($pages);
            $browsers = array_keys($detail['browsers'] ?? []);
            sort($browsers);

            return ['message' => $error->message, 'source' => $error->source, 'count' => (int) $error->total, 'first' => substr((string) $error->first_day, 0, 10), 'last' => substr((string) $error->last_day, 0, 10), 'page' => (string) (array_key_first($pages) ?? ''), 'pages' => count($pages), 'browsers' => $browsers];
        })->all();

        return ['total' => (int) $query()->sum('metric_count'), 'rows' => $rows, 'limit' => self::ROWS];
    }
}
