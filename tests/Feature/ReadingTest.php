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
use App\Support\Ui;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReadingTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 10, 24)->setTime(12, 0));
        $this->site = Website::factory()->create(['domain' => 'blog.example', 'allowed_domains' => ['blog.example'], 'track_reading' => true, 'consent_required' => false]);
    }

    private function send(array $changes = [])
    {
        $payload = array_merge(['site' => $this->site->public_id, 'host' => 'blog.example', 'path' => '/guide', 'consent' => false, 'time' => 30, 'depth' => 60, 'from' => 0, 'first' => true], $changes);

        return $this->call('POST', '/api/vitals', server: ['CONTENT_TYPE' => 'text/plain', 'HTTP_ORIGIN' => 'https://blog.example'], content: json_encode($payload));
    }

    public function test_a_view_is_counted_once_and_later_sends_only_add_to_it(): void
    {
        $this->send()->assertNoContent();
        $this->send(['time' => 10, 'depth' => 100, 'from' => 60, 'first' => false])->assertNoContent();

        $row = DB::table('stats_reading_daily')->sole();
        $this->assertSame([1, 40, 1, 1, 1, 1], array_map('intval', [$row->views, $row->seconds, $row->depth_25, $row->depth_50, $row->depth_75, $row->depth_100]));
        $this->assertSame(0, DB::table('events')->count());
    }

    public function test_it_is_refused_when_the_option_is_off_or_the_figures_are_impossible(): void
    {
        $this->send(['time' => 5000])->assertStatus(422);
        $this->send(['depth' => 140])->assertStatus(422);
        $this->site->update(['track_reading' => false]);
        $this->send()->assertForbidden();
        $this->assertSame(0, DB::table('stats_reading_daily')->count());
    }

    public function test_the_report_gives_the_time_and_the_share_who_reach_the_end(): void
    {
        $this->assertSame('true', Ui::snippetAttributes($this->site)['data-reading']);
        $this->send(['time' => 20, 'depth' => 100]);
        $this->send(['time' => 40, 'depth' => 10]);
        $owner = User::factory()->create();
        $this->site->members()->attach($owner, ['role' => 'owner']);
        $range = '?from=2026-10-18&to=2026-10-24';

        $this->actingAs($owner)->get('/sites/'.$this->site->id.'/reading'.$range)->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'sites.reading')->where('report.total', 2)->where('report.previous', 0)
            ->where('report.all.seconds', 30)->where('report.all.depth100', 50)
            ->where('report.rows.0.path', '/guide')->where('report.rows.0.views', 2)->where('report.rows.0.depth50', 50));
        $this->assertStringContainsString('/guide', $this->actingAs($owner)->get('/sites/'.$this->site->id.'/reading/export'.$range)->streamedContent());
    }
}
