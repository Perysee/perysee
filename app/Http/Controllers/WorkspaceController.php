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

use App\Analytics\AdminAttention;
use App\Analytics\Diagnostics\SiteActivity;
use App\Analytics\Reporting\BounceReports;
use App\Analytics\Reporting\Reports;
use App\Analytics\Reporting\SectionReports;
use App\Analytics\Reporting\SiteSummaries;
use App\Http\Concerns\AppliesHomeDefaults;
use App\Models\Website;
use App\Modules\Events\SchedulerWatch;
use App\Modules\ModuleExtensions;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Response;

class WorkspaceController extends Controller
{
    use AppliesHomeDefaults;

    public function dashboard(Request $request, SiteSummaries $summaries): Response
    {
        $this->applyHomeDefaults($request);
        $sites = $request->user()->websites()->whereNull('deleting_at')->orderBy('name')->paginate(20);
        SiteActivity::annotate($sites); // installation check: last event and silent flag
        // One read per table for all the sites of the page, never one per site.
        ['periods' => $periods, 'summaries' => $summaries, 'charts' => $charts, 'comparisons' => $comparisons] = $summaries->for($sites->getCollection(), $request);
        $sitePeriods = [];
        foreach ($sites as $site) {
            $sitePeriods[$site->id] = ['from' => $periods[$site->id]['from'], 'to' => $periods[$site->id]['to'], 'timezone' => $site->timezone];
        }

        $attention = array_map(fn (array $item): array => $item + ['link' => route('health', [], false)], app(AdminAttention::class)->for($request));

        if ($attention !== []) {
            app(SchedulerWatch::class)->pageLoaded($attention);
        }

        $now = now('UTC')->toIso8601String();

        return Ui::render('dashboard', compact('sites', 'summaries', 'charts', 'sitePeriods', 'comparisons', 'attention', 'now'));
    }

    /** The first page of the settings area: the instance for an administrator, their own account for anyone else. */
    public function settings(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->is_admin) {
            return redirect()->route('password.edit');
        }

        return Ui::render('settings', ['settings' => [
            'Application name' => config('app.name'),
            'Application address' => config('app.url'),
            'Instance timezone' => config('app.timezone'),
        ]]);
    }

    public function sitePage(Request $request, Website $website, string $section, Reports $reports): Response
    {
        Gate::authorize('view', $website);
        abort_if($website->deleting_at, 404);
        // The sections drawn as reports open on thirty days compared with the previous ones, like the home.
        if (in_array($section, ['sources', 'campaigns', 'countries', 'events', 'pages', 'devices', 'sessions'], true)) {
            $this->applyHomeDefaults($request);
        }
        $dimension = ['sources' => 'source', 'campaigns' => 'campaign', 'devices' => 'device', 'events' => 'event', 'pages' => 'path', 'countries' => 'country'][$section] ?? 'path';
        $period = $reports->period($request, $website);
        $technologyCoverage = [];
        if ($section === 'devices') {
            $request->validate(['dimension' => ['sometimes', 'in:device,device_brand,browser']]);
            $dimension = $request->input('dimension', 'device');
            $technologyCoverage = $reports->clientCoverage($website, $period);
        }
        if ($section === 'pages') {
            $request->validate(['dimension' => ['sometimes', 'in:path,entry_path,exit_path']]);
            $dimension = $request->input('dimension', 'path');
        }

        $mapPeriod = $period;
        unset($mapPeriod['filters']['country']);

        $report = $reports->overview($website, $period);
        $comparison = $period['compare'] === 'previous' ? $reports->comparison($website, $period, $report) : null;
        $dimensionReport = in_array($section, ['sessions', 'realtime'], true) ? null : $reports->dimensionReport($website, $period, $dimension, $request->input('value'));
        $extra = app(SectionReports::class)->section($website, $period, $section, $dimension, $report, $dimensionReport);

        return Ui::render('sites.show', $extra + ($comparison === null ? [] : ['comparison' => $comparison]) + ['website' => $website, 'period' => $period, 'report' => $report, 'continuity' => $reports->continuity($website, $period), 'moduleMarkers' => app(ModuleExtensions::class)->markers($website, $period['from'], $period['to']), 'series' => $section === 'sessions' ? $reports->series($website, $period) : [], 'dimensions' => [], 'dimension' => $dimension, 'technologyCoverage' => $technologyCoverage, 'countryContext' => $section === 'countries' ? $reports->dimensionReport($website, $mapPeriod, 'country')['map'] : [], 'recent' => $section === 'realtime' ? $reports->recent($website) : [], 'section' => $section, 'bounce' => match (true) {
            $section === 'sources' => ['sources' => app(BounceReports::class)->by($website, $period, 'source')],
            $dimension === 'entry_path' => ['entries' => app(BounceReports::class)->by($website, $period, 'entry')],
            default => null,
        }, 'dimensionReport' => $dimensionReport, 'receptionTotals' => $section === 'realtime' ? $reports->receptionTotals($website) : null]);
    }
}
