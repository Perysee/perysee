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
use App\Analytics\Reporting\GoalReports;
use App\Analytics\Reporting\ReportPresenter;
use App\Analytics\Reporting\Reports;
use App\Goals\CreateGoal;
use App\Goals\GoalDefinition;
use App\Installation\InstallationState;
use App\Models\Website;
use App\Modules\ModuleExtensions;
use App\Modules\ModuleFailures;
use App\Modules\ModuleRegistry;
use App\Modules\ModuleScope;
use App\Modules\Reports\ModuleReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Tests\TestCase;

/** The read facade for modules gives the figures of the interface, only to a module active for the site. */
class ModuleReportsTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    private int $goal;

    protected function setUp(): void
    {
        parent::setUp();
        // These tests write statistics directly, not through the aggregation that renews the report cache.
        config(['perysee.report_cache.enabled' => false]);
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $modules = $this->installationDirectory.'/modules';
        mkdir($modules);
        config(['perysee.modules_path' => $modules]);
        Cache::flush();
        foreach ([ModuleRegistry::class, ModuleFailures::class, ModuleScope::class] as $singleton) {
            app()->forgetInstance($singleton);
        }
        File::ensureDirectoryExists($modules.'/alerts');
        file_put_contents($modules.'/alerts/module.json', json_encode(['id' => 'alerts', 'name' => 'Alerts', 'version' => '1.0.0', 'core' => '0.1.0']));
        app(ModuleRegistry::class)->enable('alerts');

        $this->travelTo('2026-11-10 12:00:00');
        $this->site = Website::factory()->create(['tracking_mode' => 'sessions', 'timezone' => 'Europe/Paris']);
        $this->goal = app(CreateGoal::class)($this->site, GoalDefinition::fromInput(['name' => 'Signup', 'type' => 'event', 'value' => 'signup']));
        $this->traffic();
    }

    /** Two weeks of sessions on a few pages and sources, with sign-ups, aggregated as the scheduler would. */
    private function traffic(): void
    {
        $paths = ['/', '/pricing', '/blog/a', '/blog/b', '/docs'];
        $sources = ['direct', 'google', 'chatgpt'];
        $rows = [];
        for ($day = 1; $day <= 9; $day++) {
            for ($n = 0; $n < $day + 2; $n++) {
                $session = 's'.$day.'-'.$n;
                $time = sprintf('2026-11-%02d %02d:%02d:00', $day, 8 + $n % 10, $n);
                foreach (array_slice($paths, $n % 3, 1 + $n % 3) as $i => $path) {
                    $rows[] = $this->event($session, $time, 1, $path, $sources[$n % 3], $i);
                }
                if ($n % 4 === 0) {
                    $rows[] = $this->event($session, $time, 2, '/pricing', $sources[$n % 3], 5);
                }
            }
        }
        DB::table('events')->insert($rows);
        app(Aggregator::class)->run();
    }

    private function event(string $session, string $time, int $type, string $path, string $source, int $offset): array
    {
        return ['website_id' => $this->site->id, 'received_at' => Carbon::parse($time, 'UTC')->addSeconds($offset)->toDateTimeString(), 'event_type' => $type, 'event_name' => $type === 2 ? 'signup' : null, 'path' => $path,
            'tracking_mode' => 'sessions', 'session_key' => hash('sha256', $session), 'country_code' => $offset % 2 ? 'DE' : 'FR', 'geo_available' => true, 'device_type' => $offset % 2 ? 'mobile' : 'desktop', 'dimensions_available' => true, 'source_value' => $source, 'consent_given' => true];
    }

    private function reports(string $module = 'alerts'): ModuleReports
    {
        return app(ModuleReports::class)->for($module);
    }

    /** The interface period for the same local days: from 2 to 8 November, in the site's time zone. */
    private function interfacePeriod(array $query = ['from' => '2026-11-02', 'to' => '2026-11-08']): array
    {
        return app(Reports::class)->period(Request::create('/', 'GET', $query), $this->site);
    }

    /** @return array{Carbon, Carbon} [from, to) in UTC covering the local days 2 to 8 November. */
    private function range(string $from = '2026-11-02', string $to = '2026-11-09'): array
    {
        return [Carbon::parse($from, 'Europe/Paris')->utc(), Carbon::parse($to, 'Europe/Paris')->utc()];
    }

    public function test_totals_match_the_overview_of_the_interface(): void
    {
        [$from, $to] = $this->range();
        $overview = app(Reports::class)->overview($this->site, $this->interfacePeriod());
        $goal = app(GoalReports::class)->report($this->site, $this->goal, 1, $this->interfacePeriod());

        $totals = $this->reports()->totals($this->site->id, $from, $to);

        $this->assertSame(['period', 'pageviews', 'sessions', 'engaged_sessions', 'custom_events', 'conversions', 'availability'], array_keys($totals));
        $this->assertSame(['from' => '2026-11-02', 'to' => '2026-11-08', 'timezone' => 'Europe/Paris'], $totals['period']);
        $this->assertSame($overview['totals']['pageviews'], $totals['pageviews']);
        $this->assertSame($overview['totals']['sessions'], $totals['sessions']);
        $this->assertSame($overview['totals']['engaged_sessions'], $totals['engaged_sessions']);
        $this->assertSame($overview['totals']['custom_events'], $totals['custom_events']);
        $this->assertSame($goal['totals']['conversions'], $totals['conversions']);
        $this->assertGreaterThan(0, $totals['pageviews']);
        $this->assertGreaterThan(0, $totals['conversions']);
    }

    public function test_series_match_the_read_api_by_day_and_by_hour(): void
    {
        [$from, $to] = $this->range();
        $expected = app(ReportPresenter::class)->apiPoints(app(Reports::class)->series($this->site, $this->interfacePeriod()));
        $this->assertSame($expected, $this->reports()->series($this->site->id, $from, $to, 'day'));
        $this->assertCount(7, $expected);

        [$from, $to] = $this->range('2026-11-05', '2026-11-06');
        $hours = $this->reports()->series($this->site->id, $from, $to, 'hour');
        $this->assertSame(app(ReportPresenter::class)->apiPoints(app(Reports::class)->series($this->site, $this->interfacePeriod(['from' => '2026-11-05', 'to' => '2026-11-05', 'granularity' => 'hour']))), $hours);
        $this->assertCount(24, $hours);
    }

    public function test_breakdowns_match_the_dimension_reports_and_are_limited(): void
    {
        [$from, $to] = $this->range();
        foreach (['pages' => 'path', 'sources' => 'source', 'countries' => 'country', 'devices' => 'device'] as $name => $dimension) {
            $expected = array_slice(app(Reports::class)->dimensions($this->site, $this->interfacePeriod(), $dimension), 0, 2);
            $this->assertSame($expected, $this->reports()->breakdown($this->site->id, $from, $to, $name, 2), $name);
        }

        foreach (['entries' => 'entry_path', 'exits' => 'exit_path'] as $name => $dimension) {
            DB::table('stats_dimension_daily')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-11-03', 'dimension_type' => $dimension, 'dimension_hash' => hash('sha256', '/'.$name), 'dimension_value' => '/'.$name, 'metric_count' => 3]);
            $rows = $this->reports()->breakdown($this->site->id, $from, $to, $name, 100);
            $this->assertSame(array_slice(app(Reports::class)->dimensions($this->site, $this->interfacePeriod(), $dimension), 0, 100), $rows, $name);
            $this->assertContains(['value' => '/'.$name, 'count' => 3], $rows, $name);
        }

        for ($i = 0; $i < 150; $i++) {
            DB::table('stats_dimension_daily')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-11-03', 'dimension_type' => 'path', 'dimension_hash' => hash('sha256', '/many/'.$i), 'dimension_value' => '/many/'.$i, 'metric_count' => 1]);
        }
        $this->assertCount(100, $this->reports()->breakdown($this->site->id, $from, $to, 'pages', 500));
        $this->assertCount(20, $this->reports()->breakdown($this->site->id, $from, $to, 'pages'));

        $this->expectException(InvalidArgumentException::class);
        $this->reports()->breakdown($this->site->id, $from, $to, 'event_properties');
    }

    public function test_goals_list_the_active_goals_with_their_conversions(): void
    {
        [$from, $to] = $this->range();
        $archived = app(CreateGoal::class)($this->site, GoalDefinition::fromInput(['name' => 'Old', 'type' => 'path', 'value' => '/']));
        DB::table('goals')->where('id', $archived)->update(['archived_at' => now()]);
        $report = app(GoalReports::class)->report($this->site, $this->goal, 1, $this->interfacePeriod());

        $goals = $this->reports()->goals($this->site->id, $from, $to);

        $this->assertSame([['id' => $this->goal, 'name' => 'Signup', 'version' => 1, 'type' => 'event', 'value' => 'signup', 'match' => 'exact', 'conversions' => $report['totals']['conversions'], 'hits' => $report['totals']['hits']]], $goals);
    }

    public function test_compare_applies_the_reliability_rules_of_the_home(): void
    {
        [$from, $to] = $this->range('2026-11-05', '2026-11-08');
        [$previousFrom, $previousTo] = $this->range('2026-11-01', '2026-11-05');
        $expected = app(Reports::class)->comparison($this->site, $this->interfacePeriod(['from' => '2026-11-05', 'to' => '2026-11-07']));

        $comparison = $this->reports()->compare($this->site->id, $from, $to, $previousFrom, $previousTo);

        $this->assertSame(['period', 'previous_period', 'metrics'], array_keys($comparison));
        $this->assertSame(['from' => '2026-11-01', 'to' => '2026-11-04'], $comparison['previous_period']);
        foreach (['pageviews', 'sessions', 'custom_events'] as $metric) {
            $row = $comparison['metrics'][$metric];
            $this->assertSame(['current', 'previous', 'difference', 'percent', 'percent_allowed', 'reason'], array_keys($row));
            $this->assertSame($expected['reliability'][$metric], ['percent_allowed' => $row['percent_allowed'], 'reason' => $row['reason']], $metric);
            $this->assertSame($row['current'] - $row['previous'], $row['difference']);
            $row['percent_allowed'] ? $this->assertSame(round(($row['current'] - $row['previous']) / $row['previous'] * 100, 1), $row['percent']) : $this->assertNull($row['percent']);
        }
        // A range that includes today never gets a percentage.
        [$from, $to] = $this->range('2026-11-09', '2026-11-11');
        $this->assertSame('current_period', $this->reports()->compare($this->site->id, $from, $to, $previousFrom, $previousTo)['metrics']['pageviews']['reason']);
    }

    public function test_a_site_being_deleted_or_missing_gives_nothing(): void
    {
        [$from, $to] = $this->range();
        $this->site->forceFill(['deleting_at' => now()])->save();

        foreach ([$this->site->id, 999999] as $id) {
            $this->assertSame([], $this->reports()->totals($id, $from, $to));
            $this->assertSame([], $this->reports()->series($id, $from, $to, 'day'));
            $this->assertSame([], $this->reports()->breakdown($id, $from, $to, 'pages'));
            $this->assertSame([], $this->reports()->goals($id, $from, $to));
            $this->assertSame([], $this->reports()->compare($id, $from, $to, $from, $to));
        }
    }

    public function test_a_module_that_is_not_active_for_the_site_gets_nothing(): void
    {
        [$from, $to] = $this->range();
        $other = Website::factory()->create();
        app(ModuleScope::class)->limitTo('alerts', [$other->id]);

        $this->assertSame([], $this->reports()->totals($this->site->id, $from, $to));
        $this->assertSame([], $this->reports('unknown')->totals($other->id, $from, $to));
        $this->assertNotSame([], $this->reports()->totals($other->id, $from, $to));
        app(ModuleRegistry::class)->disable('alerts');
        $this->assertSame([], $this->reports()->totals($other->id, $from, $to));
    }

    public function test_an_invalid_range_gives_nothing_and_a_long_series_is_refused(): void
    {
        [$from, $to] = $this->range();
        $this->assertSame([], $this->reports()->totals($this->site->id, $to, $from));
        [$from, $to] = $this->range('2026-11-01', '2026-11-03');
        $this->assertSame([], $this->reports()->series($this->site->id, $from, $to, 'hour'));

        [$from, $to] = $this->range('2026-01-01', '2026-11-01');
        $this->assertNotSame([], $this->reports()->totals($this->site->id, $from, $to));
        $this->expectException(InvalidArgumentException::class);
        $this->reports()->series($this->site->id, $from, $to, 'day');
    }

    public function test_it_never_reads_the_content_of_the_collected_events(): void
    {
        [$from, $to] = $this->range();
        $reads = [];
        DB::listen(function ($query) use (&$reads): void {
            $reads[] = strtolower($query->sql);
        });

        $reports = $this->reports();
        $reports->totals($this->site->id, $from, $to);
        $reports->series($this->site->id, $from, $to, 'day');
        $reports->breakdown($this->site->id, $from, $to, 'sources');
        $reports->goals($this->site->id, $from, $to);
        $reports->compare($this->site->id, $from, $to, ...$this->range('2026-10-26', '2026-11-02'));

        // The only query on events is the freshness probe of the interface: whether some are not processed yet (no
        // content read), which the "rebuilding" rule of the comparison needs.
        $raw = array_filter($reads, fn (string $sql): bool => (bool) preg_match('/\bfrom ["`]events["`]|join ["`]events["`]/', $sql) && ! preg_match('/^select exists\(select \* from ["`]events["`] where ["`]website_id["`] = \? and ["`]processed_at["`] is null\)/', $sql));
        $this->assertSame([], array_values($raw));
    }

    public function test_the_activity_and_the_brand_of_many_sites_are_read_in_a_bounded_number_of_queries(): void
    {
        app(ModuleExtensions::class)->brand('demo', fn (?Website $site = null): array => ['name' => $site ? 'Brand of site '.$site->id : 'Agency', 'accent' => '#123456']);
        $quiet = Website::factory()->create(['first_collected_at' => now()->subDays(30)]);
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->reports()->activity([$quiet->id]); // the registry and the selection of modules are read once
        $queries = 0;
        $this->reports()->activity([$this->site->id]);
        $one = $queries;
        $queries = 0;
        $activity = $this->reports()->activity([$this->site->id, $quiet->id, 999]);

        // The same reads for one site or many: no query per site.
        $this->assertSame($one, $queries);
        $this->assertSame('2026-11-09', substr((string) $activity[$this->site->id]['last_event_at'], 0, 10));
        $this->assertNull($activity[$this->site->id]['state']);
        $this->assertSame(['last_event_at' => null, 'state' => 'silent'], $activity[$quiet->id]);
        $this->assertArrayNotHasKey(999, $activity);
        $this->assertSame(['name' => 'Brand of site '.$this->site->id, 'accent' => '#123456'], $this->reports()->brand($this->site->id));
        $this->assertSame([], $this->reports()->brand(999));
    }

    public function test_activity_and_brand_follow_the_site_selection_of_the_module(): void
    {
        app(ModuleRegistry::class)->disable('alerts');

        $this->assertSame([], $this->reports()->activity([$this->site->id]));
        $this->assertSame([], $this->reports()->brand($this->site->id));
    }
}
