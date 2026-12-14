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
use App\Analytics\Continuity\ContinuityLog;
use App\Analytics\Reporting\GoalReports;
use App\Analytics\Reporting\ReportCache;
use App\Analytics\Reporting\Reports;
use App\Goals\CreateGoal;
use App\Goals\GoalDefinition;
use App\Goals\UpdateGoal;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\QueryBudget;
use Tests\TestCase;

/**
 * The short cache of the reports: a read made twice between two aggregations costs no statistics query, an
 * aggregation of the site makes the next read fresh, and the figures are the same with and without the cache.
 */
class ReportCacheTest extends TestCase
{
    use QueryBudget;
    use RefreshDatabase;

    private Website $site;

    private Website $other;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 11, 15)->setTime(12, 0));
        $this->site = Website::factory()->create(['tracking_mode' => 'sessions']);
        $this->other = Website::factory()->create();
        $this->traffic($this->site, 3);
        $this->traffic($this->other, 2);
        app(Aggregator::class)->run();
        $this->fresh();
    }

    /** Pageviews on the 8th to the 14th: `$perDay` a day, from two sources. */
    private function traffic(Website $site, int $perDay, string $path = '/'): void
    {
        $rows = [];
        foreach (range(8, 14) as $day) {
            foreach (range(1, $perDay) as $i) {
                $rows[] = ['website_id' => $site->id, 'received_at' => sprintf('2026-11-%02d 10:%02d:00.000', $day, $i), 'event_type' => 1, 'path' => $path,
                    'source_value' => $i % 2 ? 'google' : 'newsletter.example', 'dimensions_available' => true, 'tracking_mode' => $site->tracking_mode,
                    'session_key' => $site->tracking_mode === 'sessions' ? "s{$day}-{$i}" : null, 'consent_given' => true];
            }
        }
        DB::table('events')->insert($rows);
    }

    /** A new request: what a request remembers (versions, waiting events) is forgotten, the cache is kept. */
    private function fresh(): void
    {
        app()->forgetScopedInstances();
    }

    private function period(array $query = []): array
    {
        return app(Reports::class)->period(Request::create('/', 'GET', $query + ['from' => '2026-11-08', 'to' => '2026-11-14']), $this->site);
    }

    /** Statements on the statistics tables, the ones a cache must spare. */
    private function statisticsReads(callable $work): array
    {
        return array_values(array_filter($this->queriesDuring($work), fn (string $sql): bool => (bool) preg_match('/from [`"](stats_|site_measurement_periods|continuity_log|goals|goal_versions)/', $sql)));
    }

    private function readAll(): array
    {
        $reports = app(Reports::class);
        $period = $this->period();
        $overview = $reports->overview($this->site, $period);

        return [
            'overview' => $overview,
            'series' => $reports->series($this->site, $period),
            'comparison' => $reports->comparison($this->site, $period, $overview),
            'sources' => $reports->dimensions($this->site, $period, 'source'),
            'report' => $reports->dimensionReport($this->site, $period, 'path'),
            'goals' => app(GoalReports::class)->activeWithConversions($this->site, $period),
        ];
    }

    public function test_the_same_read_twice_runs_no_statistics_query_the_second_time(): void
    {
        $first = $this->statisticsReads(fn () => $this->readAll());
        $this->fresh();
        $second = $this->statisticsReads(fn () => $this->readAll());

        $this->assertNotEmpty($first);
        $this->assertSame([], $second, implode("\n", $second));
    }

    public function test_an_aggregation_of_the_site_makes_the_next_read_fresh(): void
    {
        $before = app(Reports::class)->overview($this->site, $this->period());
        $this->traffic($this->site, 1, '/new');
        $this->fresh();
        $this->assertSame($before['totals']['pageviews'], app(Reports::class)->overview($this->site, $this->period())['totals']['pageviews'], 'still the same figures before the aggregation');
        $this->assertTrue(app(Reports::class)->overview($this->site, $this->period())['freshness']['pending'], 'but the events waiting show at once');

        app(Aggregator::class)->run();
        $this->fresh();

        $after = app(Reports::class)->overview($this->site, $this->period());
        $this->assertSame($before['totals']['pageviews'] + 7, $after['totals']['pageviews']);
        $this->assertFalse($after['freshness']['pending']);
    }

    public function test_a_long_console_process_sees_the_aggregations_of_other_processes(): void
    {
        // The scheduler runs the module tasks in one process, which nothing resets between two reads.
        $cache = app(ReportCache::class);
        $this->traffic($this->site, 1, '/new');
        $this->assertTrue($cache->pending($this->site->id));
        $version = $cache->version($this->site->id);
        $before = app(Reports::class)->overview($this->site, $this->period())['totals']['pageviews'];

        // Another process aggregates: the waiting events are gone and the version of the site changed.
        app()->instance(ReportCache::class, new ReportCache);
        app(Aggregator::class)->run();
        app()->instance(ReportCache::class, $cache);

        $this->assertFalse($cache->pending($this->site->id), 'the waiting flag is read again');
        $this->assertNotSame($version, $cache->version($this->site->id), 'the version is read again');
        $this->assertSame($before + 7, app(Reports::class)->overview($this->site, $this->period())['totals']['pageviews']);
    }

    public function test_a_request_reads_the_waiting_flag_and_the_version_once(): void
    {
        $this->traffic($this->site, 1, '/new');
        $reads = fn (): array => $this->queriesDuring(fn () => [app(ReportCache::class)->pending($this->site->id), app(ReportCache::class)->pending($this->site->id)]);
        $this->assertCount(2, $reads(), 'outside a request every read asks');

        $this->withinRequest('/sites/'.$this->site->id);
        $this->assertCount(1, $reads(), 'a request asks once');
    }

    public function test_an_aggregation_of_another_site_invalidates_nothing(): void
    {
        $this->readAll();
        $this->traffic($this->other, 1);
        app(Aggregator::class)->run();
        $this->fresh();

        $this->assertSame([], $this->statisticsReads(fn () => $this->readAll()));
    }

    public function test_different_filters_do_not_share_an_entry(): void
    {
        $reports = app(Reports::class);
        $all = $reports->dimensions($this->site, $this->period(), 'source');
        $this->fresh();
        $filtered = $reports->dimensions($this->site, $this->period(['filters' => ['source' => ['google']]]), 'source');

        $this->assertNotEquals($all, $filtered);
        $this->assertSame(['google'], array_column($filtered, 'value'));
    }

    public function test_the_figures_are_the_same_with_and_without_the_cache(): void
    {
        config(['perysee.report_cache.enabled' => false]);
        $without = $this->readAll();
        $this->fresh();
        config(['perysee.report_cache.enabled' => true]);
        $cold = $this->readAll();
        $this->fresh();
        $warm = $this->readAll();

        $this->assertEquals($without, $cold);
        $this->assertEquals($without, $warm);
    }

    public function test_a_goal_change_or_a_site_change_makes_the_next_read_fresh(): void
    {
        $goal = app(CreateGoal::class)($this->site, GoalDefinition::fromInput(['name' => 'Home', 'type' => 'path', 'value' => '/']));
        $this->fresh();
        $this->assertSame('Home', app(GoalReports::class)->activeWithConversions($this->site, $this->period())[0]['name']);

        app(UpdateGoal::class)($this->site, $goal, GoalDefinition::fromInput(['name' => 'Landing', 'type' => 'path', 'value' => '/']));
        $this->fresh();
        $this->assertSame('Landing', app(GoalReports::class)->activeWithConversions($this->site, $this->period())[0]['name']);

        $version = app(ReportCache::class)->version($this->site->id);
        $owner = User::factory()->create();
        $this->site->members()->attach($owner, ['role' => 'owner']);
        $this->actingAs($owner)->put('/sites/'.$this->site->id, ['name' => 'Renamed', 'domain' => $this->site->domain, 'allowed_domains' => $this->site->allowed_domains, 'timezone' => $this->site->timezone, 'tracking_mode' => 'sessions', 'consent_required' => true])->assertRedirect();
        $this->fresh();
        $this->assertNotSame($version, app(ReportCache::class)->version($this->site->id));
    }

    public function test_a_change_of_the_whole_instance_makes_every_site_fresh(): void
    {
        $this->readAll();
        app(ContinuityLog::class)->record('retention_change', null, ContinuityLog::BREAKS, 'all', ['days' => 30], '2026-11-10');
        $this->fresh();

        $this->assertNotEmpty($this->statisticsReads(fn () => app(Reports::class)->comparison($this->site, $this->period())));
    }

    public function test_a_public_share_link_never_writes_to_the_cache(): void
    {
        $writes = 0;
        Event::listen(KeyWritten::class, function ($event) use (&$writes): void {
            $writes += str_starts_with($event->key, 'reports:') ? 1 : 0;
        });
        request()->attributes->set('share_link', (object) ['id' => 1]);

        $this->readAll();

        $this->assertSame(0, $writes);
    }

    public function test_a_result_of_more_than_100_rows_is_not_kept(): void
    {
        $rows = [];
        foreach (range(1, 120) as $i) {
            $rows[] = ['website_id' => $this->site->id, 'received_at' => '2026-11-13 09:00:00.000', 'event_type' => 1, 'path' => '/page-'.$i, 'tracking_mode' => 'sessions', 'session_key' => 'many', 'consent_given' => true];
        }
        DB::table('events')->insert($rows);
        app(Aggregator::class)->run();
        $this->fresh();
        $period = $this->period();

        $count = fn (): int => count(app(ReportCache::class)->remember($this->site, 'test', [$period], fn (): array => array_fill(0, 101, ['value' => 'x'])));
        $this->assertSame(101, $count());
        $this->fresh();
        $computed = false;
        app(ReportCache::class)->remember($this->site, 'test', [$period], function () use (&$computed): array {
            $computed = true;

            return [];
        });
        $this->assertTrue($computed, 'a result over the row limit is computed again');
    }

    public function test_entries_expire_after_fifteen_minutes(): void
    {
        $this->readAll();
        $this->travel(16)->minutes();
        $this->fresh();

        $this->assertNotEmpty($this->statisticsReads(fn () => app(Reports::class)->series($this->site, $this->period())));
    }
}
