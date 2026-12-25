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

use App\Analytics\Reporting\Reports;
use App\Analytics\Reporting\VitalReports;
use App\Models\Website;
use App\Support\CsvSafe;
use App\Support\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Web Vitals of a site. Members only; it is not one of the shareable sections.
 */
class PerformanceController extends Controller
{
    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function load(Request $request, Website $website, Reports $reports, VitalReports $vitals): array
    {
        Gate::authorize('view', $website);
        abort_if($website->deleting_at, 404);
        $period = $reports->period($request, $website);

        return [$period, $vitals->report($website, $period)];
    }

    public function index(Request $request, Website $website, Reports $reports, VitalReports $vitals): Response
    {
        [$period, $report] = $this->load($request, $website, $reports, $vitals);

        return Ui::render('sites.performance', ['website' => $website, 'period' => $period, 'report' => $report, 'exportUrl' => route('sites.performance.export', ['website' => $website] + $request->only(['period', 'from', 'to']))]);
    }

    public function export(Request $request, Website $website, Reports $reports, VitalReports $vitals): StreamedResponse
    {
        [, $report] = $this->load($request, $website, $reports, $vitals);

        return response()->streamDownload(function () use ($report, $website): void {
            $stream = fopen('php://output', 'w');
            if ($website->is_demo) {
                fputcsv($stream, ['# demonstration data: synthetic events'], escape: '');
            }
            fputcsv($stream, ['page', 'views', 'loading_good_percent', 'reaction_good_percent', 'stability_good_percent'], escape: '');
            foreach ($report['rows'] as $row) {
                fputcsv($stream, CsvSafe::row([$row['path'], $row['views'], $row['lcp']['good'] ?? '', $row['inp']['good'] ?? '', $row['cls']['good'] ?? '']), escape: '');
            }
            fclose($stream);
        }, 'performance-'.$website->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
