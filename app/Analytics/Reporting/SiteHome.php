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

namespace App\Analytics\Reporting;

use App\Models\Website;
use Illuminate\Support\Facades\DB;

/**
 * What the home of a site shows besides its traffic: countries, channels, the funnels and what a channel is worth. Each tile reads what its own report already reads.
 */
class SiteHome
{
    public function __construct(private Reports $reports, private JourneyReports $journeys, private SectionReports $sections) {}

    /**
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>
     */
    public function tiles(Website $site, array $period): array
    {
        $sources = $this->reports->dimensions($site, $period, 'source');
        $countries = $this->reports->dimensions($site, $period, 'country');

        return [
            'countries' => array_slice($countries, 0, 10),
            'countryCount' => count($countries),
            'funnels' => $this->funnels($site, $period),
        ] + $this->sections->home($site, $period, $sources);
    }

    /**
     * The first active funnel, with its conversion and steps when a report for this very period is already calculated:
     * the home never asks for a calculation, it only reads one.
     *
     * @param  array<string, mixed>  $period
     * @return array{count: int, first: array<string, mixed>|null}
     */
    private function funnels(Website $site, array $period): array
    {
        $funnels = DB::table('funnels')->where('website_id', $site->id)->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'current_version']);
        if ($funnels->isEmpty()) {
            return ['count' => 0, 'first' => null];
        }
        // The first one with a finished report for this period; the first by name when none has one.
        $first = $funnels->first();
        $result = null;
        foreach ($funnels->take(5) as $funnel) {
            $report = $this->journeys->latestReady($site, $funnel->id, $funnel->current_version, $period);
            if ($report?->result) {
                $first = $funnel;
                $result = json_decode($report->result, true);
                break;
            }
        }

        return [
            'count' => $funnels->count(),
            'first' => [
                'name' => $first->name,
                'url' => route('sites.funnels.show', [$site, $first->id], false),
                'conversion_rate' => $result['conversion_rate'] ?? null,
                'steps' => array_map(fn (array $step): array => ['label' => $step['label'], 'count' => (int) $step['count']], $result['steps'] ?? []),
            ],
        ];
    }
}
