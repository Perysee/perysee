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

use App\Analytics\Reporting\GettingStarted;
use App\Analytics\Reporting\HealthSignals;
use App\Analytics\Reporting\Reports;
use App\Analytics\Reporting\RowTrends;
use App\Analytics\Reporting\SectionReports;
use App\Analytics\Reporting\SiteHome;
use App\Http\Concerns\AppliesHomeDefaults;
use App\Models\Website;
use App\Modules\ModuleExtensions;
use App\Support\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Response;

class SiteHomeController extends Controller
{
    use AppliesHomeDefaults;

    public function show(Request $request, Website $website, Reports $reports, SiteHome $home, SectionReports $sections): Response
    {
        Gate::authorize('view', $website);
        abort_if($website->deleting_at, 404);
        $this->applyHomeDefaults($request);
        $period = $reports->period($request, $website);
        $report = $reports->overview($website, $period);
        $series = $reports->series($website, $period);
        $comparison = $period['compare'] === 'previous' ? $reports->comparison($website, $period, $report, withSeries: true) : null;
        if ($comparison !== null) {
            app(RowTrends::class)->seed($website, $period, $comparison);
        }
        $props = ['website' => $website, 'period' => $period, 'report' => $report, 'series' => $series, 'continuity' => $reports->continuity($website, $period), 'moduleMarkers' => app(ModuleExtensions::class)->markers($website, $period['from'], $period['to'])] + $home->tiles($website, $period) + $sections->traffic($website, $period, $report, $series);
        // Behind an undeclared proxy every visitor has the same address.
        $props['proxyWarning'] = $website->track_visitors && InstanceHealthController::undeclaredProxy($request) !== null;
        $props['signals'] = app(HealthSignals::class)->for($website);
        if ($comparison !== null) {
            $props['comparison'] = $comparison;
        }

        // A filtered home reads differently: the share of all views, and the countries with their change.
        if (($period['filters'] ?? []) !== []) {
            $props['filtered'] = [
                'allViews' => $reports->overview($website, [...$period, 'filters' => []])['totals']['pageviews'],
                'countries' => app(RowTrends::class)->enrich($website, $period, 'country', array_slice($props['countries'] ?? [], 0, 7)),
            ];
        }

        // Until the first view arrives, the screen says how to install the script and what remains to do.
        if ($website->first_collected_at === null) {
            $props += app(GettingStarted::class)->for($website);
        }

        return Ui::render('sites.home', $props);
    }
}
