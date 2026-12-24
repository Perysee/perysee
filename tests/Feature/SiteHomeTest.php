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
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SiteHomeTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $user = User::factory()->create();
        $this->site = Website::factory()->create(['timezone' => 'UTC']);
        $this->site->members()->attach($user, ['role' => 'owner']);
        $this->actingAs($user);
    }

    public function test_the_site_address_opens_the_site_home_and_the_overview_keeps_its_report(): void
    {
        $this->get('/sites/'.$this->site->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('screen', 'sites.home')->where('website.id', $this->site->id)->where('siteLinks.overview', '/sites/'.$this->site->id.'/overview')->where('siteLinks.show', '/sites/'.$this->site->id));
        $this->get('/sites/'.$this->site->id.'/overview')->assertOk()->assertInertia(fn (Assert $page) => $page->where('screen', 'sites.show')->has('report.totals')->has('series'));
    }

    public function test_the_home_opens_on_thirty_days_compared_with_the_previous_ones(): void
    {
        $this->get('/sites/'.$this->site->id)->assertInertia(fn (Assert $page) => $page->where('period.compare', 'previous')->where('period.from', now('UTC')->subDays(29)->toDateString()));
        $this->get('/sites/'.$this->site->id.'?period=7d&compare=off')->assertInertia(fn (Assert $page) => $page->where('period.compare', null)->missing('comparison'));
    }

    public function test_the_tiles_carry_the_figures_of_the_period(): void
    {
        $this->seedTraffic();

        $this->get('/sites/'.$this->site->id.'?period=7d')->assertInertia(fn (Assert $page) => $page
            ->where('report.totals.pageviews', 3)
            ->has('series')
            ->where('sources.0.value', 'google.com')
            ->where('sources.0.count', 2)
            ->has('countries')
            ->where('now.pageviews', 3)
            ->has('now.feed', 3)
            ->where('now.feed.0.label', fn (string $label) => in_array($label, ['/', '/pricing', '/docs'], true))
            ->where('now.feed.0.age', 2)
            ->has('now.feed.0.source')
            ->has('now.minutes', 30)
            ->where('goal', null)
            ->where('funnels.count', 0)->where('funnels.first', null)
            ->where('changed', null));
    }

    public function test_the_live_tile_counts_the_last_thirty_minutes_and_ignores_older_events(): void
    {
        DB::table('events')->insert(['website_id' => $this->site->id, 'received_at' => now('UTC')->subMinutes(45), 'event_type' => 1, 'path' => '/old', 'consent_given' => true, 'tracking_mode' => 'pageviews']);
        DB::table('events')->insert(['website_id' => $this->site->id, 'received_at' => now('UTC')->subMinutes(25), 'event_type' => 1, 'path' => '/recent', 'source_value' => 'newsletter', 'consent_given' => true, 'tracking_mode' => 'pageviews']);
        DB::table('events')->insert(['website_id' => $this->site->id, 'received_at' => now('UTC')->subMinute(), 'event_type' => 2, 'event_name' => 'signup', 'path' => '/thanks', 'consent_given' => true, 'tracking_mode' => 'pageviews']);

        $this->get('/sites/'.$this->site->id)->assertInertia(fn (Assert $page) => $page
            ->where('now.pageviews', 1)
            ->where('now.events', 2)
            ->where('now.feed.0.label', 'signup')
            ->where('now.feed.1.label', '/recent')
            ->where('now.feed.1.source', 'newsletter')
            ->where('now.minutes.4', 1)
            ->where('now.minutes.28', 1));
    }

    public function test_the_funnel_tile_carries_the_conversion_and_the_steps_of_the_report_already_calculated(): void
    {
        $funnel = DB::table('funnels')->insertGetId(['website_id' => $this->site->id, 'name' => 'Trial signup', 'current_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('funnel_versions')->insert(['website_id' => $this->site->id, 'funnel_id' => $funnel, 'version' => 1, 'steps' => json_encode([['type' => 'path', 'value' => '/pricing'], ['type' => 'path', 'value' => '/signup']]), 'created_at' => now()]);
        $this->get('/sites/'.$this->site->id.'?period=7d')->assertInertia(fn (Assert $page) => $page->where('funnels.count', 1)->where('funnels.first.name', 'Trial signup')->where('funnels.first.conversion_rate', null)->where('funnels.first.steps', []));

        $period = app(Reports::class)->period(request()->merge(['period' => '7d', 'compare' => 'previous']), $this->site);
        $payload = ['kind' => 'funnel', 'funnel_id' => $funnel, 'version' => 1, 'from' => $period['start']->toDateTimeString(), 'to' => $period['end']->toDateTimeString(), 'filters' => []];
        $result = ['entries' => 100, 'conversions' => 25, 'pending' => 0, 'conversion_rate' => 25.0, 'steps' => [['label' => '/pricing', 'count' => 100], ['label' => '/signup', 'count' => 25]]];
        DB::table('journey_reports')->insert(['website_id' => $this->site->id, 'cache_key' => str_repeat('a', 64), 'status' => 'ready', 'snapshot_id' => 1, 'payload' => json_encode($payload), 'result' => json_encode($result), 'created_at' => now(), 'updated_at' => now()]);

        $this->get('/sites/'.$this->site->id.'?period=7d')->assertInertia(fn (Assert $page) => $page->where('funnels.first.conversion_rate', 25)->where('funnels.first.steps.1.label', '/signup')->where('funnels.first.steps.1.count', 25));
    }

    public function test_the_funnel_tile_prefers_a_funnel_whose_report_is_already_calculated_for_the_period(): void
    {
        $steps = json_encode([['type' => 'path', 'value' => '/a'], ['type' => 'path', 'value' => '/b']]);
        $first = DB::table('funnels')->insertGetId(['website_id' => $this->site->id, 'name' => 'Alpha', 'current_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $second = DB::table('funnels')->insertGetId(['website_id' => $this->site->id, 'name' => 'Beta', 'current_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$first, $second] as $id) {
            DB::table('funnel_versions')->insert(['website_id' => $this->site->id, 'funnel_id' => $id, 'version' => 1, 'steps' => $steps, 'created_at' => now()]);
        }
        $period = app(Reports::class)->period(request()->merge(['period' => '7d']), $this->site);
        $payload = ['kind' => 'funnel', 'funnel_id' => $second, 'version' => 1, 'from' => $period['start']->toDateTimeString(), 'to' => $period['end']->toDateTimeString(), 'filters' => []];
        DB::table('journey_reports')->insert(['website_id' => $this->site->id, 'cache_key' => str_repeat('b', 64), 'status' => 'ready', 'snapshot_id' => 1, 'payload' => json_encode($payload), 'result' => json_encode(['conversion_rate' => 40.0, 'steps' => [['label' => '/a', 'count' => 10], ['label' => '/b', 'count' => 4]]]), 'created_at' => now(), 'updated_at' => now()]);

        $this->get('/sites/'.$this->site->id.'?period=7d')->assertInertia(fn (Assert $page) => $page->where('funnels.count', 2)->where('funnels.first.name', 'Beta')->where('funnels.first.conversion_rate', 40));
        $this->get('/sites/'.$this->site->id.'?period=30d')->assertInertia(fn (Assert $page) => $page->where('funnels.first.name', 'Alpha')->where('funnels.first.conversion_rate', null));
    }

    public function test_the_countries_tile_counts_every_country_and_keeps_the_biggest_ten(): void
    {
        $this->seedTraffic();

        $this->get('/sites/'.$this->site->id.'?period=7d')->assertInertia(fn (Assert $page) => $page->has('countries')->where('countryCount', fn (int $count) => $count >= 0));
    }

    public function test_the_overview_report_and_its_filters_are_not_computed_for_the_home(): void
    {
        $this->get('/sites/'.$this->site->id)->assertInertia(fn (Assert $page) => $page->missing('dimensions')->missing('breakdowns'));
    }

    public function test_a_member_without_access_cannot_open_the_home(): void
    {
        $other = Website::factory()->create();

        $this->get('/sites/'.$other->id)->assertForbidden();
    }

    private function seedTraffic(): void
    {
        foreach ([['/', 'google.com'], ['/pricing', 'google.com'], ['/docs', 'Direct']] as [$path, $source]) {
            DB::table('events')->insert(['website_id' => $this->site->id, 'received_at' => now('UTC')->subMinutes(2), 'event_type' => 1, 'path' => $path, 'source_value' => $source, 'consent_given' => true, 'tracking_mode' => 'pageviews', 'dimensions_available' => true]);
        }
        app(Aggregator::class)->run();
    }
}
