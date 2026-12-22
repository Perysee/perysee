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

use App\Analytics\Continuity\ContinuityLog;
use App\Analytics\Diagnostics\SiteActivity;
use App\Analytics\Reporting\ReportCache;
use App\Analytics\Reporting\Reports;
use App\Analytics\Reporting\RowTrends;
use App\Analytics\Reporting\SectionReports;
use App\Http\Concerns\AppliesHomeDefaults;
use App\Http\Requests\SaveWebsiteRequest;
use App\Licensing\Licensing;
use App\Models\Website;
use App\Modules\Events\DomainEvents;
use App\Modules\ModuleExtensions;
use App\Support\Currencies;
use App\Support\SiteRole;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

class WebsiteController extends Controller
{
    use AppliesHomeDefaults;

    public function index(Request $request): Response
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:150']]);
        $search = trim($filters['q'] ?? '');
        $query = $request->user()->websites()->whereNull('deleting_at');
        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->where('websites.name', 'like', '%'.$search.'%')->orWhere('domain', 'like', '%'.$search.'%');
            });
        }

        $websites = $query->orderBy('name')->paginate(20)->withQueryString();
        SiteActivity::annotate($websites); // installation check: last event and silent flag

        return Ui::render('sites.index', ['websites' => $websites, 'search' => $search, 'roleLabels' => array_combine(SiteRole::values(), array_map(fn (SiteRole $role): string => $role->label(), SiteRole::cases()))]);
    }

    public function create(): Response
    {
        return Ui::render('sites.form', ['website' => new Website(['timezone' => 'UTC', 'allowed_domains' => [], 'tracking_mode' => 'pageviews', 'consent_required' => true, 'track_outbound' => false, 'track_downloads' => false, 'track_404' => false, 'track_forms' => false, 'search_params' => null, 'search_empty' => null]), 'currencies' => Currencies::CODES]);
    }

    public function store(SaveWebsiteRequest $request, Licensing $licensing): RedirectResponse
    {
        $website = DB::transaction(function () use ($request): Website {
            $website = Website::create($request->siteAttributes())->refresh();
            DB::table('site_measurement_periods')->insert(['website_id' => $website->id, 'started_at' => now('UTC'), 'mode' => $website->tracking_mode]);
            $website->members()->attach($request->user(), ['role' => 'owner']);
            $website->forgetRoles();

            return $website;
        });

        // The guide installs the tracker and waits for the first event; it can be left at any step.
        $redirect = redirect()->route('sites.onboarding', $website)->with('status', __('Site created.'));
        $warning = $licensing->sitesChanged();

        return $warning === null ? $redirect : $redirect->with('warning', $warning);
    }

    public function show(Request $request, Website $website, Reports $reports): Response|RedirectResponse
    {
        Gate::authorize('view', $website);
        abort_if($website->deleting_at, 404);
        $this->applyHomeDefaults($request);
        $period = $reports->period($request, $website);
        if ($request->input('view') === 'pages' || $request->filled('value')) {
            return redirect()->route('sites.section', ['website' => $website, 'section' => 'pages'] + $request->only(['from', 'to', 'period', 'value']));
        }

        $props = ['website' => $website, 'period' => $period, 'report' => $reports->overview($website, $period), 'series' => $reports->series($website, $period), 'dimensions' => $reports->dimensions($website, $period, 'path', $request->input('value')), 'continuity' => $reports->continuity($website, $period), 'moduleMarkers' => app(ModuleExtensions::class)->markers($website, $period['from'], $period['to']), 'dimension' => 'path', 'breakdowns' => ['source' => $reports->dimensions($website, $period, 'source')]];
        if ($period['compare'] === 'previous') {
            $props['comparison'] = $reports->comparison($website, $period, $props['report']);
        }
        if (isset($props['comparison'])) {
            app(RowTrends::class)->seed($website, $period, $props['comparison']);
        }
        $props += app(SectionReports::class)->traffic($website, $period, $props['report'], $props['series'], withSources: true);

        return Ui::render('sites.show', $props);
    }

    public function destroy(Request $request, Website $website, Licensing $licensing): RedirectResponse
    {
        Gate::authorize('delete', $website);
        $request->validate(['confirmation' => ['required', 'string', Rule::in([$website->domain])]]);
        DB::transaction(function () use ($website): void {
            $locked = Website::whereKey($website->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill(['deleting_at' => $locked->deleting_at ?? now('UTC')])->save();
        });
        // A site being deleted no longer counts: Perysee may lift an over-limit warning at once.
        $licensing->sitesChanged();

        return redirect()->route('sites.index')->with('status', 'Collection stopped. Site data will be deleted in bounded batches by the scheduled maintenance.');
    }

    public function tracking(Website $website): Response
    {
        Gate::authorize('seeSetup', $website);
        abort_if($website->deleting_at, 404);

        return Ui::render('sites.tracking', compact('website'));
    }

    public function edit(Website $website): Response
    {
        Gate::authorize('update', $website);
        abort_if($website->deleting_at, 404);

        return Ui::render('sites.form', compact('website') + ['currencies' => Currencies::CODES]);
    }

    public function update(SaveWebsiteRequest $request, Website $website, ContinuityLog $continuity): RedirectResponse
    {
        $events = DB::transaction(function () use ($request, $website, $continuity): array {
            $locked = Website::whereKey($website->id)->lockForUpdate()->firstOrFail();
            $data = $request->siteAttributes();
            if (($locked->first_collected_at || DB::table('events')->where('website_id', $locked->id)->exists()) && $data['timezone'] !== $locked->timezone) {
                throw ValidationException::withMessages(['timezone' => 'The reporting timezone is fixed after the first collected event.']);
            }
            abort_if($locked->deleting_at, 409);
            $changes = $continuity->diffWebsite($locked, $data, $request->user()->id);
            if (isset($data['tracking_mode']) && $data['tracking_mode'] !== $locked->tracking_mode) {
                $changed = now('UTC')->format('Y-m-d H:i:s.v');
                DB::table('site_measurement_periods')->where('website_id', $locked->id)->whereNull('ended_at')->update(['ended_at' => $changed]);
                DB::table('site_measurement_periods')->insert(['website_id' => $locked->id, 'started_at' => $changed, 'mode' => $data['tracking_mode']]);
            }
            $locked->update($data);
            // Its time zone, mode or currency shape the reports of the site.
            app(ReportCache::class)->bump($locked->id);

            return $changes;
        }, 3);
        // After the commit, once the response is sent: a replayed transaction publishes nothing twice (ADR 005, 009).
        foreach ($events as $event) {
            app(DomainEvents::class)->publishAfterResponse($event);
        }

        return redirect()->route('sites.show', $website)->with('status', __('Site updated.'));
    }
}
