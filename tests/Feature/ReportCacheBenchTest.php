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

use App\Analytics\Reporting\GoalReports;
use App\Analytics\Reporting\Reports;
use App\Goals\CreateGoal;
use App\Goals\GoalDefinition;
use App\Installation\InstallationState;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Not a check: a measure, run by hand with PERYSEE_BENCH=1. For each cached report it prints the time of the
 * computation against the time of a write then a read of its result in the file cache, the store of a shared host
 * (CACHE_STORE=file). A report is worth caching only when its computation costs clearly more than that write.
 */
class ReportCacheBenchTest extends TestCase
{
    use RefreshDatabase;

    public function test_computation_against_file_cache(): void
    {
        if (! getenv('PERYSEE_BENCH')) {
            $this->markTestSkipped('A measure: run it with PERYSEE_BENCH=1.');
        }
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 11, 15)->setTime(12, 0));
        $site = Website::factory()->create(['tracking_mode' => 'sessions']);
        // 90 days of a mid-size site: 400 pages, 60 sources, 30 countries, a few devices, 20 event names.
        $daily = $dimensions = [];
        foreach (range(1, 90) as $offset) {
            $date = now('UTC')->subDays($offset)->toDateString();
            $daily[] = ['website_id' => $site->id, 'stat_date' => $date, 'pageviews' => 4000, 'sessions' => 1500, 'session_pageviews' => 4000, 'custom_events' => 300, 'dimension_pageviews' => 4000, 'country_pageviews' => 4000];
            foreach (['path' => 400, 'source' => 60, 'country' => 30, 'device' => 3, 'event' => 20, 'campaign' => 10] as $type => $count) {
                foreach (range(1, $count) as $i) {
                    $value = $type === 'country' ? chr(65 + intdiv($i, 26)).chr(65 + $i % 26) : "{$type}-{$i}";
                    $dimensions[] = ['website_id' => $site->id, 'stat_date' => $date, 'dimension_type' => $type, 'dimension_hash' => hash('sha256', $value), 'dimension_value' => $value, 'metric_count' => 1000 - $i];
                }
            }
        }
        DB::table('stats_daily')->insert($daily);
        foreach (array_chunk($dimensions, 500) as $chunk) {
            DB::table('stats_dimension_daily')->insert($chunk);
        }
        DB::table('site_measurement_periods')->insert(['website_id' => $site->id, 'started_at' => '2026-01-01 00:00:00', 'mode' => 'sessions']);
        $goal = app(CreateGoal::class)($site, GoalDefinition::fromInput(['name' => 'Signup', 'type' => 'event', 'value' => 'event-1']));
        $directory = sys_get_temp_dir().'/perysee-bench-cache-'.bin2hex(random_bytes(4));
        config(['cache.stores.bench' => ['driver' => 'file', 'path' => $directory], 'perysee.report_cache.enabled' => false]);

        $reports = app(Reports::class);
        $lines = [];
        foreach (['7d' => '2026-11-08', '30d' => '2026-10-16', '90d' => '2026-08-17'] as $label => $from) {
            $period = $reports->period(Request::create('/', 'GET', ['from' => $from, 'to' => '2026-11-14']), $site);
            $overview = $reports->overview($site, $period);
            $reads = [
                'overview' => fn () => $reports->overview($site, $period),
                'series' => fn () => $reports->series($site, $period),
                'comparison' => fn () => $reports->comparison($site, $period, $overview),
                'dimensions:path' => fn () => $reports->dimensions($site, $period, 'path'),
                'dimensions:source' => fn () => $reports->dimensions($site, $period, 'source'),
                'dimensionReport:path' => fn () => $reports->dimensionReport($site, $period, 'path'),
                'dimensionReport:country' => fn () => $reports->dimensionReport($site, $period, 'country'),
                'goals' => fn () => app(GoalReports::class)->activeWithConversions($site, $period),
                'goal' => fn () => app(GoalReports::class)->report($site, $goal, 1, $period),
                'goalCoverage' => fn () => app(GoalReports::class)->coverage($site, $goal, 1, $period),
                'clientCoverage' => fn () => $reports->clientCoverage($site, $period),
            ];
            foreach ($reads as $name => $read) {
                $read();
                [$compute, $value] = $this->time($read);
                $store = Cache::store('bench');
                [$write] = $this->time(fn () => $store->put('bench:'.$name.$label, ['value' => $value], 900));
                [$get] = $this->time(fn () => $store->get('bench:'.$name.$label));
                $bytes = strlen(serialize(['value' => $value]));
                $lines[] = sprintf('%-4s %-24s compute %7.2f ms | file write %5.2f ms, read %5.2f ms | %6d bytes | %s', $label, $name, $compute, $write, $get, $bytes, $compute > 2 * ($write + $get) ? 'cache' : 'no gain');
            }
        }
        File::deleteDirectory($directory);
        fwrite(STDERR, "\n".DB::getDriverName()."\n".implode("\n", $lines)."\n");
        $this->assertNotEmpty($lines);
    }

    /** The median of five runs, in milliseconds, and the last result. */
    private function time(callable $work): array
    {
        $times = [];
        $value = null;
        foreach (range(1, 5) as $ignored) {
            $start = hrtime(true);
            $value = $work();
            $times[] = (hrtime(true) - $start) / 1e6;
        }
        sort($times);

        return [$times[2], $value];
    }
}
