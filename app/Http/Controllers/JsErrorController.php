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

use App\Analytics\Reporting\JsErrorReports;
use App\Analytics\Reporting\Reports;
use App\Models\Website;
use App\Support\CsvSafe;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The JavaScript errors of a site. Members only; it is not one of the shareable sections.
 */
class JsErrorController extends Controller
{
    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function load(Request $request, Website $website, Reports $reports, JsErrorReports $errors): array
    {
        Gate::authorize('view', $website);
        abort_if($website->deleting_at, 404);
        $period = $reports->period($request, $website);

        return [$period, $errors->report($website, $period)];
    }

    public function index(Request $request, Website $website, Reports $reports, JsErrorReports $errors): Response
    {
        [$period, $report] = $this->load($request, $website, $reports, $errors);

        return Ui::render('sites.errors', ['website' => $website, 'period' => $period, 'report' => $report, 'resolveUrl' => Gate::allows('manageMeasurement', $website) ? route('sites.errors.resolve', $website) : null, 'exportUrl' => route('sites.errors.export', ['website' => $website] + $request->only(['period', 'from', 'to']))]);
    }

    public function resolve(Request $request, Website $website, JsErrorReports $errors): RedirectResponse
    {
        Gate::authorize('manageMeasurement', $website);
        abort_if($website->deleting_at, 404);
        $errors->resolve($website, $request->validate(['hash' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]+$/']])['hash']);

        return back();
    }

    public function export(Request $request, Website $website, Reports $reports, JsErrorReports $errors): StreamedResponse
    {
        [, $report] = $this->load($request, $website, $reports, $errors);

        return response()->streamDownload(function () use ($report, $website): void {
            $stream = fopen('php://output', 'w');
            if ($website->is_demo) {
                fputcsv($stream, ['# demonstration data: synthetic events'], escape: '');
            }
            fputcsv($stream, ['message', 'at', 'count', 'first_day', 'last_day', 'main_page', 'pages', 'browsers'], escape: '');
            foreach ($report['rows'] as $row) {
                fputcsv($stream, CsvSafe::row([$row['message'], $row['source'], $row['count'], $row['first'], $row['last'], $row['page'], $row['pages'], implode(' ', $row['browsers'])]), escape: '');
            }
            fclose($stream);
        }, 'errors-'.$website->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
