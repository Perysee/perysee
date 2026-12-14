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

use App\Analytics\InstanceHealth;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GoalPagesTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->site = Website::factory()->create(['tracking_mode' => 'sessions']);
        $owner = User::factory()->create();
        $this->site->members()->attach($owner, ['role' => 'owner']);
        $this->actingAs($owner);
        $this->post('/sites/'.$this->site->id.'/goals', ['name' => 'Signup', 'type' => 'event', 'value' => 'signup'])->assertRedirect();
    }

    public function test_the_goals_list_links_to_each_goal_inside_the_application(): void
    {
        $this->get('/sites/'.$this->site->id.'/goals')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('goals.0.url', fn (string $url) => str_starts_with($url, '/sites/'.$this->site->id.'/goals/'))
            ->where('goals.0.update_url', fn (string $url) => str_starts_with($url, '/sites/')));
    }

    public function test_a_goal_whose_current_version_is_missing_is_listed_with_its_latest_one(): void
    {
        $goal = (int) DB::table('goals')->value('id');
        DB::table('goals')->where('id', $goal)->update(['current_version' => 7]);

        $this->get('/sites/'.$this->site->id.'/goals')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('goals.0.value', 'signup')->where('goals.0.current_version', 1));
    }

    public function test_the_goal_page_says_when_the_scheduler_is_not_running(): void
    {
        $goal = (int) DB::table('goals')->value('id');
        $url = '/sites/'.$this->site->id.'/goals/'.$goal;
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('schedulerStopped', true));

        app(InstanceHealth::class)->put('heartbeat', now('UTC')->toIso8601String());
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('schedulerStopped', false));
    }
}
