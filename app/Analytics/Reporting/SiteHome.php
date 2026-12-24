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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the home of a site shows besides its traffic: the last quarter of an hour, where visitors come from and
 * stay, one goal, the funnels, and the one thing that moved. Each tile reads what its own report already reads.
 */
class SiteHome
{
    private const LIVE_MINUTES = 30;

    public function __construct(private Reports $reports, private GoalReports $goals, private WhatChanged $changed, private JourneyReports $journeys, private SectionReports $sections) {}

    /**
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>
     */
    public function tiles(Website $site, array $period): array
    {
        $sources = $this->reports->dimensions($site, $period, 'source');
        $changed = null;
        if (($period['compare'] ?? null) === 'previous') {
            $changed = $this->changed->describe(array_slice($sources, 0, 30), array_slice($this->reports->dimensions($site, $this->reports->previousPeriod($period, $site), 'source'), 0, 30));
        }

        $countries = $this->reports->dimensions($site, $period, 'country');

        return [
            'sources' => array_slice($sources, 0, 5),
            'countries' => array_slice($countries, 0, 10),
            'countryCount' => count($countries),
            'now' => $this->now($site),
            'goal' => $this->goal($site, $period),
            'funnels' => $this->funnels($site, $period),
            'changed' => $changed,
        ] + $this->sections->home($site, $period, $sources);
    }

    /**
     * The last half hour: pageviews and events, one count per minute (oldest first), and the latest five lines.
     *
     * @return array{pageviews: int, events: int, minutes: list<int>, feed: list<array{age: int, label: string, source: string}>}
     */
    private function now(Website $site): array
    {
        $now = Carbon::now('UTC');
        $events = DB::table('events')->where('website_id', $site->id)->where('received_at', '>=', $now->copy()->subMinutes(self::LIVE_MINUTES))
            ->orderByDesc('received_at')->orderByDesc('id')->limit(500)->get(['received_at', 'event_type', 'event_name', 'path', 'source_value', 'referrer_host']);
        $minutes = array_fill(0, self::LIVE_MINUTES, 0);
        $feed = [];
        foreach ($events as $event) {
            $age = max(0, (int) floor(Carbon::parse($event->received_at, 'UTC')->diffInSeconds($now, true) / 60));
            if ($age < self::LIVE_MINUTES) {
                $minutes[self::LIVE_MINUTES - 1 - $age]++;
            }
            if (count($feed) < 5) {
                $feed[] = ['age' => $age, 'label' => $event->event_type === 2 ? ($event->event_name ?: 'event') : $event->path, 'source' => strtolower($event->source_value ?? ($event->referrer_host ?: 'direct'))];
            }
        }

        return ['pageviews' => $events->where('event_type', 1)->count(), 'events' => $events->count(), 'minutes' => $minutes, 'feed' => $feed];
    }

    /**
     * The first active goal with its result for the period: conversions and rate on a site that measures sessions, hits otherwise.
     *
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>|null
     */
    private function goal(Website $site, array $period): ?array
    {
        $goal = DB::table('goals')->where('website_id', $site->id)->whereNull('archived_at')->orderBy('name')->first();
        $definition = $goal ? $this->goals->definition($site, $goal->id) : null;
        $version = $definition ? $this->goals->version($definition) : null;
        if (! $version) {
            return null;
        }
        $totals = (clone $this->goals->query($site, $goal->id, $version->version, $period))->selectRaw('SUM(conversions) AS conversions, SUM(hits) AS hits')->first();
        $sessions = $site->tracking_mode === 'sessions' ? (int) app(SegmentReports::class)->query($site, $period)->sum('sessions') : null;
        $conversions = (int) $totals->conversions;

        return [
            'id' => $goal->id,
            'name' => $goal->name,
            'url' => route('sites.goals.show', [$site, $goal->id], false),
            'hits' => (int) $totals->hits,
            'conversions' => $sessions === null ? null : $conversions,
            'rate' => $sessions ? round($conversions / $sessions * 100, 1) : null,
        ];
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
