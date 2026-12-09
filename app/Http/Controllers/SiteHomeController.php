<?php

namespace App\Http\Controllers;

use App\Analytics\Reporting\Reports;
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

    public function show(Request $request, Website $website, Reports $reports, SiteHome $home): Response
    {
        Gate::authorize('view', $website);
        abort_if($website->deleting_at, 404);
        $this->applyHomeDefaults($request);
        $period = $reports->period($request, $website);
        $report = $reports->overview($website, $period);
        $props = ['website' => $website, 'period' => $period, 'report' => $report, 'series' => $reports->series($website, $period), 'continuity' => $reports->continuity($website, $period), 'moduleMarkers' => app(ModuleExtensions::class)->markers($website, $period['from'], $period['to'])] + $home->tiles($website, $period);
        if ($period['compare'] === 'previous') {
            $props['comparison'] = $reports->comparison($website, $period, $report, withSeries: true);
        }

        return Ui::render('sites.home', $props);
    }
}
