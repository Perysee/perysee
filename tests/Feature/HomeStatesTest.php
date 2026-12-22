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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The two states of the home that differ from the usual one: a site without a first view, and a filtered period. */
class HomeStatesTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-25 12:00:00');
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $user = User::factory()->create();
        $this->site = Website::factory()->create(['timezone' => 'UTC', 'tracking_mode' => 'sessions', 'first_collected_at' => null]);
        $this->site->members()->attach($user, ['role' => 'owner']);
        $this->actingAs($user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_site_without_a_first_view_gets_the_steps_and_the_snippet(): void
    {
        $props = $this->get('/sites/'.$this->site->id)->assertOk()->viewData('page')['props'];

        $this->assertSame(1, $props['gettingStarted']['done']);
        $this->assertSame(['created', 'installed', 'view', 'goal'], array_column($props['gettingStarted']['steps'], 'key'));
        $this->assertStringContainsString('<script', $props['snippet']['code']);
        $this->assertArrayNotHasKey('filtered', $props);
    }

    public function test_a_site_that_received_a_view_does_not(): void
    {
        $this->site->forceFill(['first_collected_at' => '2026-10-01 00:00:00'])->save();

        $props = $this->get('/sites/'.$this->site->id)->assertOk()->viewData('page')['props'];

        $this->assertArrayNotHasKey('gettingStarted', $props);
    }

    public function test_a_filtered_home_carries_all_the_views_to_compute_the_share(): void
    {
        $this->site->forceFill(['first_collected_at' => '2026-10-01 00:00:00'])->save();
        foreach ([['google.com', 30], ['bing.com', 70]] as [$source, $count]) {
            DB::table('stats_dimension_daily')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-10-20', 'dimension_type' => 'source', 'dimension_hash' => hash('sha256', $source), 'dimension_value' => $source, 'metric_count' => $count]);
        }
        $query = 'from=2026-10-19&to=2026-10-25';

        $plain = $this->get('/sites/'.$this->site->id.'?'.$query)->assertOk()->viewData('page')['props'];
        $filtered = $this->get('/sites/'.$this->site->id.'?'.$query.'&filters[source][]=google.com')->assertOk()->viewData('page')['props'];

        $this->assertArrayNotHasKey('filtered', $plain);
        $this->assertArrayHasKey('allViews', $filtered['filtered']);
        $this->assertIsArray($filtered['filtered']['countries']);
    }
}
