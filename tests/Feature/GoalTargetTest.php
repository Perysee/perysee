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
use Tests\TestCase;

class GoalTargetTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    private User $owner;

    private int $goal;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 10, 10)->setTime(12, 0));
        $this->site = Website::factory()->create(['tracking_mode' => 'sessions']);
        $this->owner = User::factory()->create();
        $this->site->members()->attach($this->owner, ['role' => 'owner']);
        $this->actingAs($this->owner)->post('/sites/'.$this->site->id.'/goals', ['name' => 'Signup', 'type' => 'event', 'value' => 'signup'])->assertRedirect();
        $this->goal = (int) DB::table('goals')->value('id');
    }

    private function converted(string $day, int $count): void
    {
        DB::table('stats_goal_daily')->insert(['website_id' => $this->site->id, 'goal_id' => $this->goal, 'version' => 1, 'stat_date' => $day, 'bucket_start' => $day.' 00:00:00', 'segment_hash' => hash('sha256', $day), 'conversions' => $count, 'hits' => $count, 'dimensions' => '[]']);
    }

    private function progress(): ?array
    {
        return $this->actingAs($this->owner)->get('/sites/'.$this->site->id.'/goals')->assertOk()->viewData('page')['props']['goals'][0]['target'] ?? null;
    }

    public function test_a_goal_without_target_says_nothing(): void
    {
        $this->assertNull($this->progress());
    }

    public function test_the_target_compares_the_month_with_its_pace_and_projects_its_end(): void
    {
        $this->actingAs($this->owner)->put('/sites/'.$this->site->id.'/goals/'.$this->goal.'/target', ['monthly' => 93])->assertRedirect();
        $this->converted('2026-09-30', 50);
        $this->converted('2026-10-02', 20);
        $this->converted('2026-10-09', 20);

        // Ten days of 31: 30 were expected, 40 are there, and the pace ends at 124.
        $this->assertSame(['monthly' => 93, 'done' => 40, 'expected' => 30, 'projected' => 124, 'month' => 'October'], $this->progress());
        $this->assertSame(1, (int) DB::table('goals')->value('current_version'));

        $this->actingAs($this->owner)->put('/sites/'.$this->site->id.'/goals/'.$this->goal.'/target', ['monthly' => null])->assertRedirect();
        $this->assertNull($this->progress());
    }

    public function test_only_who_manages_the_measurement_sets_a_target(): void
    {
        $viewer = User::factory()->create();
        $this->site->members()->attach($viewer, ['role' => 'viewer']);

        $this->actingAs($viewer)->put('/sites/'.$this->site->id.'/goals/'.$this->goal.'/target', ['monthly' => 5])->assertForbidden();
        $this->actingAs($this->owner)->put('/sites/'.$this->site->id.'/goals/'.$this->goal.'/target', ['monthly' => 0])->assertSessionHasErrors('monthly');
    }
}
