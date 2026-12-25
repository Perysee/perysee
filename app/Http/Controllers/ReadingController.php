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

use App\Analytics\Reporting\ReadingReports;
use App\Analytics\Reporting\Reports;
use App\Models\Website;
use App\Support\CsvSafe;
use App\Support\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * How the pages of a site are read. Members only; it is not one of the shareable sections.
 */
class ReadingController extends Controller
{
    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function load(Request $request, Website $website, Reports $reports, ReadingReports $reading): array
    {
        Gate::authorize('view', $website);
        abort_if($website->deleting_at, 404);
        $period = $reports->period($request, $website);

        return [$period, $reading->report($website, $period)];
    }

    public function index(Request $request, Website $website, Reports $reports, ReadingReports $reading): Response
    {
        [$period, $report] = $this->load($request, $website, $reports, $reading);

        return Ui::render('sites.reading', ['website' => $website, 'period' => $period, 'report' => $report, 'exportUrl' => route('sites.reading.export', ['website' => $website] + $request->only(['period', 'from', 'to']))]);
    }

    public function export(Request $request, Website $website, Reports $reports, ReadingReports $reading): StreamedResponse
    {
        [, $report] = $this->load($request, $website, $reports, $reading);

        return response()->streamDownload(function () use ($report, $website): void {
            $stream = fopen('php://output', 'w');
            if ($website->is_demo) {
                fputcsv($stream, ['# demonstration data: synthetic events'], escape: '');
            }
            fputcsv($stream, ['page', 'views', 'average_seconds', 'reached_25_percent', 'reached_50_percent', 'reached_75_percent', 'reached_end_percent'], escape: '');
            foreach ($report['rows'] as $row) {
                fputcsv($stream, CsvSafe::row([$row['path'], $row['views'], $row['seconds'], $row['depth25'], $row['depth50'], $row['depth75'], $row['depth100']]), escape: '');
            }
            fclose($stream);
        }, 'reading-'.$website->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
