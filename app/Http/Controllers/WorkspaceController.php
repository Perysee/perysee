<?php

namespace App\Http\Controllers;

use App\Analytics\AdminAttention;
use App\Analytics\Diagnostics\SiteActivity;
use App\Analytics\Reporting\Reports;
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

    public function dashboard(Request $request, Reports $reports): Response
    {
        $this->applyHomeDefaults($request);
        $sites = $request->user()->websites()->whereNull('deleting_at')->orderBy('name')->paginate(20);
        SiteActivity::annotate($sites); // installation check: last event and silent flag
        $summaries = [];
        $charts = [];
        $sitePeriods = [];
        $comparisons = [];
        foreach ($sites as $site) {
            $period = $reports->period($request, $site);
            $sitePeriods[$site->id] = ['from' => $period['from'], 'to' => $period['to'], 'timezone' => $site->timezone];
            $summaries[$site->id] = $reports->overview($site, $period);
            $charts[$site->id] = $reports->series($site, $period);
            if ($period['compare'] === 'previous') {
                $comparisons[$site->id] = $reports->comparison($site, $period, $summaries[$site->id], totalsOnly: true, withSeries: true);
            }
        }

        $attention = array_map(fn (array $item): array => $item + ['link' => route('health', [], false)], app(AdminAttention::class)->for($request));

        if ($attention !== []) {
            app(SchedulerWatch::class)->pageLoaded($attention);
        }

        $now = now('UTC')->toIso8601String();

        return Ui::render('dashboard', compact('sites', 'summaries', 'charts', 'sitePeriods', 'comparisons', 'attention', 'now'));
    }

    public function pixels(): Response
    {
        return Ui::render('placeholder', ['title' => 'Pixels', 'description' => 'Manage lightweight tracking pixels from one place.', 'message' => 'Pixel tracking will be available in a future release. You can already measure pageviews with Lueur.', 'icon' => 'grid-dots', 'website' => null]);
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
        if ($section === 'pixels') {
            return Ui::render('placeholder', ['title' => 'Pixels', 'description' => 'Tracking pixels', 'message' => 'Available in a future release.', 'icon' => 'grid-dots', 'website' => $website]);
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

        return Ui::render('sites.show', ['website' => $website, 'period' => $period, 'report' => $reports->overview($website, $period), 'continuity' => $reports->continuity($website, $period), 'moduleMarkers' => app(ModuleExtensions::class)->markers($website, $period['from'], $period['to']), 'series' => $section === 'sessions' ? $reports->series($website, $period) : [], 'dimensions' => [], 'dimension' => $dimension, 'technologyCoverage' => $technologyCoverage, 'countryContext' => $section === 'countries' ? $reports->dimensionReport($website, $mapPeriod, 'country')['map'] : [], 'recent' => $section === 'realtime' ? $reports->recent($website) : [], 'section' => $section, 'dimensionReport' => in_array($section, ['sessions', 'realtime'], true) ? null : $reports->dimensionReport($website, $period, $dimension, $request->input('value')), 'receptionTotals' => $section === 'realtime' ? $reports->receptionTotals($website) : null]);
    }
}
