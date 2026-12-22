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
use App\Funnels\CreateFunnel;
use App\Funnels\FunnelDefinition;
use App\Goals\CreateGoal;
use App\Goals\GoalDefinition;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\QueryBudget;
use Tests\TestCase;

/**
 * The SQL cost of the main administration pages, on a week of aggregated data. Each budget is the level measured when
 * it was set plus a small margin; the measure is written next to it as "sqlite / mariadb" (use budget() when they differ). A rise must be explained
 * in its pull request. A page must never make one query per site or per row: the dashboard is checked with 1 and 30 sites.
 */
class AdminPagesQueryBudgetTest extends TestCase
{
    use QueryBudget;
    use RefreshDatabase;

    private User $admin;

    private Website $site;

    private int $goal;

    private int $funnel;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 11, 15)->setTime(12, 0));
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->site = $this->siteWithTraffic(['tracking_mode' => 'sessions']);
        $this->goal = app(CreateGoal::class)($this->site, GoalDefinition::fromInput(['name' => 'Signup', 'type' => 'event', 'value' => 'signup']));
        $this->funnel = app(CreateFunnel::class)($this->site, FunnelDefinition::fromInput(['name' => 'Shop', 'steps' => [
            ['type' => 'path', 'value' => '/pricing', 'match' => 'exact'],
            ['type' => 'event', 'value' => 'signup'],
        ]]));
        app(Aggregator::class)->run();
    }

    /** A site the administrator owns, with a week of pageviews and events from several sources, countries and devices. */
    private function siteWithTraffic(array $attributes = []): Website
    {
        $site = Website::factory()->create($attributes);
        $site->members()->attach($this->admin, ['role' => 'owner']);
        $sessions = ($attributes['tracking_mode'] ?? 'pageviews') === 'sessions';
        $rows = [];
        foreach (range(1, 7) as $day) {
            foreach (range(0, 11) as $i) {
                $rows[] = [
                    'website_id' => $site->id, 'received_at' => sprintf('2026-11-%02d %02d:%02d:00', 7 + $day, 8 + $i % 10, $i), 'event_type' => $i % 4 === 3 ? 2 : 1,
                    'event_name' => $i % 4 === 3 ? 'signup' : null, 'path' => ['/', '/pricing', '/blog/a', '/blog/b'][$i % 4],
                    'country_code' => ['FR', 'BE', 'US'][$i % 3], 'geo_available' => true, 'device_type' => ['mobile', 'desktop'][$i % 2],
                    'source_value' => ['google', 'chatgpt', 'newsletter.example'][$i % 3], 'dimensions_available' => true,
                    'tracking_mode' => $sessions ? 'sessions' : 'pageviews', 'session_key' => $sessions ? 'session-'.$day.'-'.intdiv($i, 3) : null, 'consent_given' => true,
                ];
            }
        }
        DB::table('events')->insert($rows);
        $site->forceFill(['first_collected_at' => '2026-11-08 08:00:00'])->save();

        return $site;
    }

    private function week(): string
    {
        return '?from=2026-11-08&to=2026-11-14&compare=off';
    }

    private function page(string $url): callable
    {
        return fn () => $this->actingAs($this->admin)->get($url)->assertOk();
    }

    public function test_the_dashboard_makes_the_same_queries_with_1_and_30_sites(): void
    {
        // Measured 15 / 15 (230 before the summaries of the sites were read in one batch).
        $one = $this->assertQueryBudget(17, $this->page('/dashboard'), 'dashboard, 1 site');
        foreach (range(2, 30) as $ignored) {
            $this->siteWithTraffic();
        }
        app(Aggregator::class)->run();
        $thirty = $this->assertQueryBudget(17, $this->page('/dashboard'), 'dashboard, 30 sites');

        $this->assertSame(count($one), count($thirty), "The dashboard makes a query per site:\n".implode("\n", $thirty));
    }

    public function test_the_home_of_a_site(): void
    {
        // Measured 31 / 31 before the redesign blocks; 38 on SQLite with the channels, the top pages, pages per session, the gap, the weekdays, the hours and the insight (grouped reads, none per row; the second visit is cached).
        $this->assertQueryBudget(40, $this->page('/sites/'.$this->site->id), 'site home');
    }

    public function test_the_overview_report(): void
    {
        // Measured 19 / 19.
        $this->assertQueryBudget(21, $this->page('/sites/'.$this->site->id.'/overview'.$this->week()), 'overview');
    }

    /** @return iterable<string, array{string, int}> the section and its budget; measured 17 / 17, countries 21 / 21, devices 18 / 18; with the redesign blocks (SQLite): sources 21 (channels, series, what grew), countries 28 (regions, series, country detail), campaigns 23 (rows, sessions, goal conversions, mediums) */
    public static function sections(): iterable
    {
        foreach (['pages' => 19, 'sources' => 23, 'countries' => 30, 'devices' => 20, 'events' => 19, 'sessions' => 19, 'campaigns' => 25, 'realtime' => 19] as $section => $budget) {
            yield $section => [$section, $budget];
        }
    }

    #[DataProvider('sections')]
    public function test_each_report(string $section, int $budget): void
    {
        $this->assertQueryBudget($budget, $this->page('/sites/'.$this->site->id.'/'.$section.$this->week()), $section);
    }

    public function test_the_goals(): void
    {
        // Measured 11 / 11 and 26 / 26; the list is 18 on SQLite with the change, the series and the rate of each goal.
        $this->assertQueryBudget(20, $this->page('/sites/'.$this->site->id.'/goals'.$this->week()), 'goals');
        $this->assertQueryBudget(29, $this->page('/sites/'.$this->site->id.'/goals/'.$this->goal.$this->week()), 'goal');
    }

    public function test_the_funnels(): void
    {
        // Measured 10 / 10 and 15 / 15.
        $this->assertQueryBudget(12, $this->page('/sites/'.$this->site->id.'/funnels'), 'funnels');
        $this->assertQueryBudget(17, $this->page('/sites/'.$this->site->id.'/funnels/'.$this->funnel.$this->week()), 'funnel');
    }

    /**
     * A page and its budget on a second visit, once the report cache holds its figures. Measured on both engines (first
     * visit in brackets): dashboard 10 (15), home 18 (31), overview 10 (19), pages 10 (17), countries 10 (21), goal 13 (26).
     *
     * @return iterable<string, array{string, int}>
     */
    public static function cachedPages(): iterable
    {
        yield 'dashboard' => ['/dashboard', 12];
        yield 'site home' => ['/sites/{site}', 20];
        yield 'overview' => ['/sites/{site}/overview?from=2026-11-08&to=2026-11-14&compare=off', 12];
        yield 'pages' => ['/sites/{site}/pages?from=2026-11-08&to=2026-11-14', 12];
        yield 'countries' => ['/sites/{site}/countries?from=2026-11-08&to=2026-11-14&compare=off', 12];
        yield 'goal' => ['/sites/{site}/goals/{goal}?from=2026-11-08&to=2026-11-14', 15];
    }

    #[DataProvider('cachedPages')]
    public function test_a_second_visit_reads_the_report_cache(string $url, int $budget): void
    {
        $url = str_replace(['{site}', '{goal}'], [(string) $this->site->id, (string) $this->goal], $url);
        $first = $this->queriesDuring($this->page($url));
        app()->forgetScopedInstances();
        $second = $this->assertQueryBudget($budget, $this->page($url), $url.', second visit');

        $this->assertLessThan(count($first), count($second), "The second visit of {$url} did not use the report cache.");
    }

    public function test_the_settings_of_a_site(): void
    {
        // Measured 9 / 9.
        $this->assertQueryBudget(11, $this->page('/sites/'.$this->site->id.'/edit'), 'site settings');
    }

    public function test_the_health_page(): void
    {
        // Measured 28 / 28.
        $this->assertQueryBudget(31, $this->page('/health'), 'health');
    }
}
