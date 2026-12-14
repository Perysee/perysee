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

class SharedShellPropsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function site(User $user, string $name, ?int $lastEventDaysAgo, bool $collected = true, bool $demo = false): Website
    {
        $site = Website::factory()->create(['name' => $name, 'first_collected_at' => $collected ? now('UTC')->subDays(40) : null]);
        $site->forceFill(['is_demo' => $demo])->save();
        $site->members()->attach($user, ['role' => 'owner']);
        if ($lastEventDaysAgo !== null) {
            DB::table('events')->insert(['website_id' => $site->id, 'received_at' => now('UTC')->subDays($lastEventDaysAgo), 'event_type' => 1, 'path' => '/', 'consent_given' => true]);
        }

        return $site;
    }

    public function test_every_page_tells_which_sites_are_waiting_or_silent(): void
    {
        $user = User::factory()->create();
        $this->site($user, 'A active', 0);
        $this->site($user, 'B silent', 8);
        $this->site($user, 'C waiting', null, collected: false);
        $this->site($user, 'D demo', null, collected: false, demo: true);

        $this->actingAs($user)->get('/sites')->assertInertia(fn (Assert $page) => $page
            ->where('navigation.0.state', null)
            ->where('navigation.1.state', 'silent')
            ->where('navigation.2.state', 'waiting')
            ->where('navigation.3.state', null));
    }

    public function test_the_sidebar_states_cost_one_query_whatever_the_number_of_sites(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 12) as $number) {
            $this->site($user, sprintf('Site %02d', $number), 1);
        }
        $this->actingAs($user);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->get('/account/password')->assertOk();

        $this->assertCount(1, array_filter($queries, fn (string $sql): bool => str_contains($sql, 'max(received_at)')), implode(' | ', $queries));
    }

    public function test_every_page_carries_the_last_consolidation_in_the_instance_timezone(): void
    {
        $this->actingAs(User::factory()->create())->get('/sites')->assertInertia(fn (Assert $page) => $page
            ->where('consolidatedAt', null)
            ->where('instanceTimezone', config('app.timezone')));

        app(InstanceHealth::class)->put('aggregate_success', '2026-11-09T08:17:00+00:00');

        $this->get('/sites')->assertInertia(fn (Assert $page) => $page->where('consolidatedAt', '2026-11-09T08:17:00+00:00'));
    }

    public function test_only_administrators_are_told_that_the_instance_needs_attention(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/sites')->assertInertia(fn (Assert $page) => $page->where('adminAttention', true)->where('adminIssues', 1));
        $this->actingAs(User::factory()->create())->get('/sites')->assertInertia(fn (Assert $page) => $page->where('adminAttention', false)->where('adminIssues', 0));

        app(InstanceHealth::class)->put('heartbeat', now('UTC')->toIso8601String());

        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/sites')->assertInertia(fn (Assert $page) => $page->where('adminAttention', false));
    }

    public function test_the_home_page_checks_the_instance_once(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $reads = 0;
        DB::listen(function ($query) use (&$reads): void {
            $reads += in_array('heartbeat', $query->bindings, true) ? 1 : 0;
        });

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('adminAttention', true)->where('attention.0.code', 'scheduler'));

        $this->assertSame(1, $reads);
    }
}
