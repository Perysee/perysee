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

namespace App\Http\Controllers\Api\V1;

use App\Analytics\Reporting\BounceReports;
use App\Analytics\Reporting\BrokenLinkReports;
use App\Analytics\Reporting\CrawlerReports;
use App\Analytics\Reporting\DimensionReports;
use App\Analytics\Reporting\EventPropertyReports;
use App\Analytics\Reporting\JsErrorReports;
use App\Analytics\Reporting\ReadingReports;
use App\Analytics\Reporting\ReportPresenter;
use App\Analytics\Reporting\Reports;
use App\Analytics\Reporting\ReportSections;
use App\Analytics\Reporting\VisitorReports;
use App\Analytics\Reporting\VitalReports;
use App\Http\Api\ApiError;
use App\Http\Api\ApiScopes;
use App\Http\Controllers\Controller;
use App\Models\Website;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The overview, the time series and the dimension reports. Every field comes from an allow-list in ReportPresenter. */
class ReportController extends Controller
{
    private const DIMENSIONS = ['path', 'entry_path', 'exit_path', 'source', 'campaign', 'device', 'device_brand', 'browser', 'country', 'event'];

    public function __construct(private Reports $reports, private ReportPresenter $presenter) {}

    private function site(Request $request): Website
    {
        return $request->attributes->get('api_site');
    }

    /** The period of the request, after the scope check: a request a token may not make is refused before any query. */
    private function period(Request $request, string $scope): array
    {
        ApiScopes::require($request, $scope);
        $period = $this->reports->period($request, $this->site($request));
        ApiScopes::requireForPeriod($request, $period);

        return $period;
    }

    public function overview(Request $request): JsonResponse
    {
        $site = $this->site($request);
        $period = $this->period($request, 'overview');
        $overview = $this->reports->overview($site, $period);
        $data = $this->presenter->apiOverviewOf($overview, $this->reports->continuity($site, $period));
        // Present once sessions have ended in the period.
        $bounce = app(BounceReports::class)->report($site, $period);
        if ($bounce['rate'] !== null) {
            $data['bounce_rate'] = $bounce['rate'];
        }
        if ($visitors = app(VisitorReports::class)->report($site, $period)) {
            $data['visitors'] = $visitors['total'];
        }
        if ($period['compare'] === 'previous') {
            $data['comparison'] = $this->presenter->apiComparisonOf($this->reports->comparison($site, $period, $overview));
        }

        return response()->json(['data' => $data, 'meta' => ['api_version' => 1]]);
    }

    public function timeseries(Request $request): JsonResponse
    {
        $site = $this->site($request);
        $period = $this->period($request, 'overview');

        return response()->json(['data' => [
            'period' => ['from' => $period['from'], 'to' => $period['to'], 'timezone' => $site->timezone],
            'granularity' => $period['granularity'],
            'points' => $this->presenter->apiPoints($this->reports->series($site, $period)),
            'continuity' => $this->reports->continuity($site, $period),
        ], 'meta' => ['api_version' => 1]]);
    }

    /** What one event carried: its count and amounts, and the most frequent values of each of its properties. */
    public function eventProperties(Request $request, EventPropertyReports $properties, string $name): JsonResponse
    {
        $site = $this->site($request);
        $period = $this->period($request, 'events');
        $report = $properties->report($site, $period, $name);
        $totals = fn (array $report): array => ['count' => (int) max([0, ...array_column($report['keys'], 'count')]), 'value' => max([0, ...array_column($report['keys'], 'value')])];
        $data = [
            'event' => $report['event'],
            'period' => ['from' => $period['from'], 'to' => $period['to'], 'timezone' => $site->timezone],
            'currency' => $report['currency'],
            ...$totals($report),
            'keys' => $report['keys'],
        ];
        if ($period['compare'] === 'previous') {
            $data['previous'] = $totals($properties->report($site, $this->reports->previousPeriod($period, $site), $name));
        }

        return response()->json(['data' => $data, 'meta' => ['api_version' => 1]]);
    }

    /** The addresses that were not found in the period, with where each link was. */
    public function brokenLinks(Request $request, BrokenLinkReports $links): JsonResponse
    {
        $site = $this->site($request);
        $period = $this->period($request, 'events');

        return response()->json(['data' => ['period' => ['from' => $period['from'], 'to' => $period['to'], 'timezone' => $site->timezone]] + $links->report($site, $period), 'meta' => ['api_version' => 1]]);
    }

    /** The JavaScript errors of the period, most frequent first. */
    public function errors(Request $request, JsErrorReports $errors): JsonResponse
    {
        $site = $this->site($request);
        $period = $this->period($request, 'events');

        return response()->json(['data' => ['period' => ['from' => $period['from'], 'to' => $period['to'], 'timezone' => $site->timezone]] + $errors->report($site, $period), 'meta' => ['api_version' => 1]]);
    }

    /** Web Vitals of the period, for the whole site and per page. */
    public function performance(Request $request, VitalReports $vitals): JsonResponse
    {
        $site = $this->site($request);
        $period = $this->period($request, 'events');

        return response()->json(['data' => ['period' => ['from' => $period['from'], 'to' => $period['to'], 'timezone' => $site->timezone]] + $vitals->report($site, $period), 'meta' => ['api_version' => 1]]);
    }

    /** How the pages were read in the period. */
    public function reading(Request $request, ReadingReports $reading): JsonResponse
    {
        $site = $this->site($request);
        $period = $this->period($request, 'events');

        return response()->json(['data' => ['period' => ['from' => $period['from'], 'to' => $period['to'], 'timezone' => $site->timezone]] + $reading->report($site, $period), 'meta' => ['api_version' => 1]]);
    }

    /** The AI robots of the period and the pages they read. */
    public function crawlers(Request $request, CrawlerReports $crawlers): JsonResponse
    {
        $site = $this->site($request);
        $period = $this->period($request, 'events');

        return response()->json(['data' => ['period' => ['from' => $period['from'], 'to' => $period['to'], 'timezone' => $site->timezone]] + $crawlers->report($site, $period), 'meta' => ['api_version' => 1]]);
    }

    public function dimension(Request $request, string $dimension): JsonResponse
    {
        if (! in_array($dimension, self::DIMENSIONS, true)) {
            throw ApiError::notFound();
        }
        $site = $this->site($request);
        $period = $this->period($request, ReportSections::sectionOf($dimension));
        $value = $request->query('value');
        $report = $this->presenter->dimensionReport($site, $period, $dimension, is_string($value) ? $value : null);

        return response()->json(['data' => [
            'dimension' => $dimension,
            'period' => ['from' => $period['from'], 'to' => $period['to'], 'timezone' => $site->timezone],
            'total' => $report['total'],
            'distinct_values' => $report['distinct_values'],
            // Entry and exit pages count sessions, not pageviews.
            'series' => array_map(fn (array $point): array => in_array($dimension, DimensionReports::SESSION_DIMENSIONS, true) ? ['date' => $point['date'], 'sessions' => $point['sessions']] : ['date' => $point['date'], 'pageviews' => $point['pageviews'], 'custom_events' => $point['custom_events']], $report['series']),
            'rows' => $report['data'],
        ], 'meta' => ['api_version' => 1, 'limit' => 100, 'truncated' => $report['distinct_values'] > count($report['data'])]]);
    }
}
