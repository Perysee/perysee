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

use App\Analytics\Diagnostics\SiteActivity;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** What every page pays for the sidebar: the activity of the sites is read at most once a minute. */
class SharedPropsCostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function eventReads(callable $read): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $read();
        $count = collect(DB::getQueryLog())->filter(fn (array $query) => preg_match('/from [`"]events[`"]/', $query['query']))->count();
        DB::disableQueryLog();

        return $count;
    }

    public function test_the_sidebar_reads_the_activity_of_the_sites_once_a_minute(): void
    {
        $sites = Website::factory()->count(3)->create(['first_collected_at' => now('UTC')->subDays(10)]);
        DB::table('events')->insert(['website_id' => $sites[0]->id, 'received_at' => now('UTC')->subHour(), 'path' => '/', 'consent_given' => true]);

        $this->assertSame(1, $this->eventReads(fn () => SiteActivity::states($sites->toBase())));
        $this->assertSame(0, $this->eventReads(fn () => SiteActivity::states($sites->toBase())), 'the second page within a minute reads nothing');
        $states = SiteActivity::states($sites->toBase());
        $this->assertNull($states[$sites[0]->id]);
        $this->assertSame('silent', $states[$sites[1]->id]);

        $this->travel(61)->seconds();
        $this->assertSame(1, $this->eventReads(fn () => SiteActivity::states($sites->toBase())));
    }

    public function test_a_site_page_checks_the_owner_role_once(): void
    {
        $site = Website::factory()->create();
        $owner = User::factory()->create();
        $site->members()->attach($owner, ['role' => 'owner']);
        $this->actingAs($owner);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/sites/'.$site->id.'/tracking')->assertOk();
        $roleChecks = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'site_members') && str_contains($query['query'], '."role"') || str_contains($query['query'], 'site_members') && str_contains($query['query'], '.`role`'))->count();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(2, $roleChecks, "{$roleChecks} checks of the owner role on one page");
    }
}
