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

namespace Tests\Feature;

use App\Analytics\Aggregation\Aggregator;
use App\Analytics\Reporting\Reports;
use App\Analytics\Reporting\SiteSummaries;
use App\Installation\InstallationState;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\QueryBudget;
use Tests\TestCase;

/**
 * The dashboard reads the summaries of all its sites at once. What it shows must be exactly what each site's own
 * reports give, whatever the time zone, the measurement history, the continuity log or the events still waiting.
 */
class SiteSummariesTest extends TestCase
{
    use QueryBudget;
    use RefreshDatabase;

    /** @var list<Website> */
    private array $sites;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 11, 15)->setTime(1, 30));
        $this->sites = [
            Website::factory()->create(['timezone' => 'Pacific/Auckland', 'tracking_mode' => 'sessions']),
            Website::factory()->create(['timezone' => 'America/Los_Angeles']),
            Website::factory()->create(['timezone' => 'UTC', 'tracking_mode' => 'sessions']),
        ];
        foreach ($this->sites as $index => $site) {
            $rows = [];
            foreach (range(0, 40) as $hour) {
                $rows[] = ['website_id' => $site->id, 'received_at' => now('UTC')->subHours($hour * 18)->format('Y-m-d H:i:s.v'), 'event_type' => $hour % 5 === 0 ? 2 : 1, 'event_name' => $hour % 5 === 0 ? 'signup' : null,
                    'path' => '/p'.($hour % 3), 'tracking_mode' => $site->tracking_mode, 'session_key' => $site->tracking_mode === 'sessions' ? 's'.intdiv($hour, 2) : null, 'consent_given' => true];
            }
            DB::table('events')->insert($rows);
            // The first site changed its measurement during the previous period, the second logged a break.
            if ($index === 0) {
                DB::table('site_measurement_periods')->where('website_id', $site->id)->delete();
                DB::table('site_measurement_periods')->insert([
                    ['website_id' => $site->id, 'started_at' => '2026-09-01 00:00:00', 'ended_at' => '2026-10-10 00:00:00', 'mode' => 'pageviews'],
                    ['website_id' => $site->id, 'started_at' => '2026-10-10 00:00:00', 'ended_at' => null, 'mode' => 'sessions'],
                ]);
            }
        }
        DB::table('continuity_log')->insert([
            'website_id' => $this->sites[1]->id, 'kind' => 'setting', 'scope' => 'all', 'severity' => 'breaks', 'occurred_at' => '2026-10-20 10:00:00.000', 'data_from' => null, 'payload' => '{}',
        ]);
        app(Aggregator::class)->run();
        // The third site still has an event waiting.
        DB::table('events')->insert(['website_id' => $this->sites[2]->id, 'received_at' => now('UTC')->format('Y-m-d H:i:s.v'), 'path' => '/late', 'tracking_mode' => 'sessions', 'session_key' => 'late', 'consent_given' => true]);
    }

    /** @return array{0: array, 1: array, 2: array} what the dashboard computed site by site before the batch */
    private function oneByOne(Request $request): array
    {
        $reports = app(Reports::class);
        $summaries = $charts = $comparisons = [];
        foreach ($this->sites as $site) {
            $period = $reports->period($request, $site);
            $summaries[$site->id] = $reports->overview($site, $period);
            $charts[$site->id] = $reports->series($site, $period);
            if ($period['compare'] === 'previous') {
                $comparisons[$site->id] = $reports->comparison($site, $period, $summaries[$site->id], totalsOnly: true, withSeries: true);
            }
        }

        return [$summaries, $charts, $comparisons];
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function requests(): iterable
    {
        yield '30 days compared' => [['period' => '30d', 'compare' => 'previous']];
        yield '7 days' => [['period' => '7d']];
        yield 'today by hour, compared' => [['period' => 'today', 'compare' => 'previous']];
        yield 'a range across the measurement change' => [['from' => '2026-10-01', 'to' => '2026-10-31', 'compare' => 'previous']];
    }

    #[DataProvider('requests')]
    public function test_the_batch_gives_what_each_site_gives_alone(array $query): void
    {
        $request = Request::create('/dashboard', 'GET', $query);
        [$summaries, $charts, $comparisons] = $this->oneByOne($request);
        $batch = app(SiteSummaries::class)->for(collect($this->sites), $request);

        $this->assertEquals($summaries, $batch['summaries']);
        $this->assertEquals($charts, $batch['charts']);
        $this->assertEquals($comparisons, $batch['comparisons']);
    }

    public function test_the_batch_reads_each_table_once_whatever_the_number_of_sites(): void
    {
        config(['perysee.report_cache.enabled' => false]);
        $request = Request::create('/dashboard', 'GET', ['period' => '30d', 'compare' => 'previous']);
        $three = $this->queriesDuring(fn () => app(SiteSummaries::class)->for(collect($this->sites), $request));
        $one = $this->queriesDuring(fn () => app(SiteSummaries::class)->for(collect([$this->sites[0]]), $request));

        $this->assertSame(count($one), count($three), implode("\n", $three));
    }

    public function test_sites_the_cache_holds_are_not_read_again(): void
    {
        $this->withinRequest('/dashboard');
        $request = Request::create('/dashboard', 'GET', ['period' => '30d', 'compare' => 'previous']);
        $cold = app(SiteSummaries::class)->for(collect($this->sites), $request);
        app()->forgetScopedInstances();
        $warm = $this->queriesDuring(fn () => $this->assertEquals($cold, app(SiteSummaries::class)->for(collect($this->sites), $request)));

        // Only whether events wait is read again, for all the sites at once.
        $this->assertCount(1, $warm, implode("\n", $warm));
        $this->assertStringContainsString('processed_at', $warm[0]);
    }
}
