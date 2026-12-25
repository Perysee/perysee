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

namespace App\Http\Controllers;

use App\Analytics\Reporting\VisitorReports;
use App\Analytics\Continuity\ContinuityLog;
use App\Analytics\Reporting\Filters;
use App\Analytics\Reporting\Reports;
use App\Analytics\Reporting\SegmentReports;
use App\Models\Website;
use App\Support\CsvSafe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    private function authorizeSite(Website $site): void
    {
        Gate::authorize('view', $site);
        abort_if($site->deleting_at, 404);
    }

    public function api(Request $request, Website $website, string $report, Reports $reports): JsonResponse
    {
        $this->authorizeSite($website);
        $period = $reports->period($request, $website);
        $data = match ($report) {
            'overview' => $this->overview($reports, $website, $period),
            'timeseries' => ['data' => $reports->series($website, $period)],
            'dimensions' => $reports->dimensionReport($website, $period, $request->input('dimension', 'path'), $request->input('value')),
            'recent' => ['data' => $reports->recent($website), 'totals' => $reports->receptionTotals($website), 'checked_at' => now('UTC')->toIso8601String()],
        };

        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>
     */
    private function overview(Reports $reports, Website $website, array $period): array
    {
        $overview = $reports->overview($website, $period);

        return $period['compare'] === 'previous' ? $overview + ['comparison' => $reports->comparison($website, $period, $overview)] : $overview;
    }

    /**
     * The latest day of the period from which an earlier figure of the export is not comparable, if any: a break
     * of the continuity log that reaches pageviews, sessions or events (a goals-only break is not in this file).
     *
     * @param  list<array{at: string, kind: string, scope: string, severity: string}>  $entries
     */
    private function incomparableSince(array $entries): ?string
    {
        $days = array_column(array_filter($entries, fn (array $entry): bool => $entry['severity'] === ContinuityLog::BREAKS && in_array($entry['scope'], ['all', 'sessions', 'pageviews', 'events'], true)), 'at');

        return $days === [] ? null : max($days);
    }

    public function filterOptions(Request $request, Website $website, Reports $reports): JsonResponse
    {
        $this->authorizeSite($website);
        $data = $request->validate(['filter_dimension' => ['required', 'in:'.implode(',', Filters::DIMENSIONS)], 'q' => ['nullable', 'string', 'max:150']]);

        return response()->json(['data' => app(SegmentReports::class)->options($website, $reports->period($request, $website), $data['filter_dimension'], $data['q'] ?? '')])->header('Cache-Control', 'no-store, private');
    }

    public function export(Request $request, Website $website, Reports $reports): StreamedResponse
    {
        $this->authorizeSite($website);
        $period = $reports->period($request, $website);
        $dimension = $request->input('dimension');

        return response()->streamDownload(function () use ($reports, $website, $period, $dimension, $request): void {
            $stream = fopen('php://output', 'w');
            if ($website->is_demo) {
                fputcsv($stream, ['# demonstration data: synthetic events'], escape: '');
            }
            if ($since = $this->incomparableSince($reports->continuity($website, $period))) {
                fputcsv($stream, CsvSafe::row(['# not comparable before '.$since]), escape: '');
            }
            if ($dimension) {
                fputcsv($stream, ['value', 'count'], escape: '');
                foreach ($reports->dimensions($website, $period, $dimension, $request->input('value')) as $row) {
                    fputcsv($stream, CsvSafe::row([$row['value'], $row['count']]), escape: '');
                }
            } else {
                $daily = array_merge($period, ['granularity' => 'day']);
                // Visitors of each day, for a site that counts them.
                $visitors = app(VisitorReports::class)->report($website, $daily);
                $byDay = $visitors === null ? null : array_column($visitors['series'], 'count', 'date');
                fputcsv($stream, ['date', 'pageviews', 'custom_events', 'sessions_started', 'session_availability', ...($byDay === null ? [] : ['visitors'])], escape: '');
                foreach ($reports->series($website, $daily) as $row) {
                    fputcsv($stream, [$row['date'], $row['pageviews'], $row['custom_events'], $row['sessions'], $row['session_availability'], ...($byDay === null ? [] : [$byDay[$row['date']] ?? 0])], escape: '');
                }
            }
            fclose($stream);
        }, 'perysee-'.$website->id.'-'.$period['from'].'-'.$period['to'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
