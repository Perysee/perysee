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

use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardPresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    public function test_overview_keeps_the_period_when_opening_breakdowns_and_exports(): void
    {
        $site = Website::factory()->create();
        $user = User::factory()->create();
        $site->members()->attach($user, ['role' => 'viewer']);
        DB::table('stats_daily')->insert(['website_id' => $site->id, 'stat_date' => '2026-10-24', 'pageviews' => 12]);
        DB::table('stats_dimension_daily')->insert(['website_id' => $site->id, 'stat_date' => '2026-10-24', 'dimension_type' => 'source', 'dimension_hash' => hash('sha256', 'newsletter.example'), 'dimension_value' => 'newsletter.example', 'metric_count' => 8]);
        $response = $this->actingAs($user)->get('/sites/'.$site->id.'?from=2026-10-24&to=2026-10-24');
        $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('report.totals.pageviews', 12));
        $response->assertInertia(fn (Assert $page) => $page->where('period.from', '2026-10-24')->where('period.to', '2026-10-24')->where('siteLinks.sources', '/sites/'.$site->id.'/sources')->where('report.totals.pageviews', 12)->where('report.availability.sessions', 'unavailable')->where('canUpdate', false));
    }

    public function test_reception_page_keeps_recent_events_separate_from_historical_totals(): void
    {
        $site = Website::factory()->create();
        $user = User::factory()->create();
        $site->members()->attach($user, ['role' => 'owner']);
        DB::table('stats_daily')->insert(['website_id' => $site->id, 'stat_date' => now('UTC')->toDateString(), 'pageviews' => 91827]);
        DB::table('events')->insert(['website_id' => $site->id, 'received_at' => now('UTC'), 'path' => '/just-arrived', 'consent_given' => true]);
        $this->actingAs($user)->get('/sites/'.$site->id.'/realtime')->assertOk()->assertInertia(fn (Assert $page) => $page->where('section', 'realtime')->where('recent.0.path', '/just-arrived')->where('receptionTotals.events', 1)->where('receptionTotals.pageviews', 1));
    }

    public function test_workspace_cards_show_only_member_sites_with_real_totals(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $site = Website::factory()->create(['name' => 'My journal']);
        $site->members()->attach($user, ['role' => 'viewer']);
        Website::factory()->create(['name' => 'Hidden client']);
        DB::table('stats_daily')->insert(['website_id' => $site->id, 'stat_date' => now('UTC')->toDateString(), 'pageviews' => 42]);
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->where('screen', 'dashboard')->has('sites.data', 1)->where('sites.data.0.name', 'My journal')->where('summaries.'.$site->id.'.totals.pageviews', 42))->assertDontSee('Hidden client');
    }

    public function test_dashboard_compares_each_site_with_the_previous_period_only_when_asked(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $site = Website::factory()->create();
        $site->members()->attach($user, ['role' => 'viewer']);
        DB::table('stats_daily')->insert([
            ['website_id' => $site->id, 'stat_date' => '2026-10-24', 'pageviews' => 12],
            ['website_id' => $site->id, 'stat_date' => '2026-10-23', 'pageviews' => 5],
        ]);
        $this->actingAs($user)->get('/dashboard?from=2026-10-24&to=2026-10-24&compare=previous')->assertOk()->assertInertia(fn (Assert $page) => $page->where('summaries.'.$site->id.'.totals.pageviews', 12)->where('comparisons.'.$site->id.'.totals.pageviews', 5));
        $this->actingAs($user)->get('/dashboard?from=2026-10-24&to=2026-10-24&compare=off')->assertOk()->assertInertia(fn (Assert $page) => $page->where('comparisons', []));
    }

    public function test_dashboard_comparison_carries_the_previous_series_for_the_charts(): void
    {
        $user = User::factory()->create();
        $site = Website::factory()->create();
        $site->members()->attach($user, ['role' => 'viewer']);
        DB::table('stats_daily')->insert([
            ['website_id' => $site->id, 'stat_date' => '2026-10-24', 'pageviews' => 12],
            ['website_id' => $site->id, 'stat_date' => '2026-10-23', 'pageviews' => 9],
            ['website_id' => $site->id, 'stat_date' => '2026-10-22', 'pageviews' => 7],
            ['website_id' => $site->id, 'stat_date' => '2026-10-21', 'pageviews' => 5],
        ]);

        $this->actingAs($user)->get('/dashboard?from=2026-10-23&to=2026-10-24&compare=previous')->assertInertia(fn (Assert $page) => $page
            ->has('comparisons.'.$site->id.'.series', 2)
            ->where('comparisons.'.$site->id.'.series.0.pageviews', 5)
            ->where('comparisons.'.$site->id.'.series.0.rank', 0)
            ->where('comparisons.'.$site->id.'.series.1.pageviews', 7));
    }

    public function test_dashboard_gives_no_previous_series_while_a_site_is_being_consolidated(): void
    {
        $user = User::factory()->create();
        $site = Website::factory()->create();
        $site->members()->attach($user, ['role' => 'viewer']);
        DB::table('events')->insert(['website_id' => $site->id, 'received_at' => '2026-10-24 10:00:00', 'event_type' => 1, 'path' => '/', 'consent_given' => true]);

        $this->actingAs($user)->get('/dashboard?from=2026-10-24&to=2026-10-24&compare=previous')->assertInertia(fn (Assert $page) => $page
            ->where('comparisons.'.$site->id.'.totals', null)
            ->missing('comparisons.'.$site->id.'.series'));
    }

    public function test_home_opens_on_thirty_days_compared_with_the_previous_ones(): void
    {
        $user = User::factory()->create();
        $site = Website::factory()->create(['timezone' => 'UTC']);
        $site->members()->attach($user, ['role' => 'viewer']);

        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('period.from', now('UTC')->subDays(29)->toDateString())
            ->where('period.to', now('UTC')->toDateString())
            ->has('comparisons.'.$site->id.'.series', 30));
    }

    public function test_home_keeps_the_period_asked_for_and_can_stop_comparing(): void
    {
        $user = User::factory()->create();
        $site = Website::factory()->create(['timezone' => 'UTC']);
        $site->members()->attach($user, ['role' => 'viewer']);

        $this->actingAs($user)->get('/dashboard?period=7d&compare=off')->assertInertia(fn (Assert $page) => $page
            ->where('period.from', now('UTC')->subDays(6)->toDateString())
            ->where('comparisons', []));
        $this->actingAs($user)->get('/dashboard?period=7d')->assertInertia(fn (Assert $page) => $page->has('comparisons.'.$site->id.'.series', 7));
    }
}
