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
use App\Support\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Response;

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

        return Ui::render('sites.performance', ['website' => $website, 'period' => $period, 'report' => $report]);
    }
}
