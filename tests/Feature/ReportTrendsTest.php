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

class ReportTrendsTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 10, 24)->setTime(12, 0));
        $this->site = Website::factory()->create(['track_404' => true, 'track_errors' => true, 'track_vitals' => true]);
        $this->owner = User::factory()->create();
        $this->site->members()->attach($this->owner, ['role' => 'owner']);
    }

    private function broken(string $day, string $path, int $count = 1): void
    {
        DB::table('stats_broken_link_daily')->insert(['website_id' => $this->site->id, 'stat_date' => $day, 'link_hash' => hash('sha256', $path), 'path' => $path, 'source' => '/', 'metric_count' => $count]);
    }

    private function failed(string $day, string $message, int $count = 1, string $path = '/', string $browser = 'Firefox'): void
    {
        DB::table('stats_js_error_daily')->insert(['website_id' => $this->site->id, 'stat_date' => $day, 'row_hash' => hash('sha256', $message.$path.$browser), 'message' => $message, 'source' => 'app.js:1', 'path' => $path, 'browser' => $browser, 'metric_count' => $count]);
    }

    private function measured(string $day, string $path, int $good, int $poor): void
    {
        DB::table('stats_vital_daily')->insert(['website_id' => $this->site->id, 'stat_date' => $day, 'path_hash' => hash('sha256', $path), 'path' => $path, 'lcp_good' => $good, 'lcp_poor' => $poor]);
    }

    private function open(string $report, string $query = '?from=2026-10-18&to=2026-10-24'): array
    {
        return $this->actingAs($this->owner)->get('/sites/'.$this->site->id.'/'.$report.$query)->assertOk()->viewData('page')['props'];
    }

    public function test_broken_links_compare_with_the_days_before_and_give_one_point_per_day(): void
    {
        $this->broken('2026-10-12', '/a', 2);
        $this->broken('2026-10-20', '/a', 3);

        $report = $this->open('broken-links')['report'];

        $this->assertSame([3, 2], [$report['total'], $report['previous']]);
        $this->assertCount(7, $report['series']);
        $this->assertSame(['date' => '2026-10-20', 'count' => 3], $report['series'][2]);
    }

    public function test_an_error_is_new_when_never_seen_before_the_period(): void
    {
        $this->failed('2026-10-01', 'Old');
        $this->failed('2026-10-20', 'Old', 2);
        $this->failed('2026-10-21', 'Fresh', 1, '/cart', 'Safari');

        $report = $this->open('errors')['report'];

        $this->assertSame([false, true], array_column($report['rows'], 'new'));
        $this->assertSame([['path' => '/cart', 'count' => 1]], $report['rows'][1]['pageCounts']);
        $this->assertSame([['browser' => 'Safari', 'count' => 1]], $report['rows'][1]['browserCounts']);
        $this->assertSame([3, 0], [$report['total'], $report['previous']]);
    }

    public function test_a_resolved_error_comes_back_when_it_happens_again(): void
    {
        $this->failed('2026-10-24', 'Boom', 2);
        $hash = $this->open('errors')['report']['rows'][0]['hash'];

        $this->actingAs($this->owner)->post('/sites/'.$this->site->id.'/errors/resolve', ['hash' => $hash])->assertRedirect();
        $this->assertTrue($this->open('errors')['report']['rows'][0]['resolved']);

        DB::table('stats_js_error_daily')->where('website_id', $this->site->id)->increment('metric_count');
        $this->assertFalse($this->open('errors')['report']['rows'][0]['resolved']);
    }

    public function test_only_who_manages_the_measurement_resolves_an_error(): void
    {
        $viewer = User::factory()->create();
        $this->site->members()->attach($viewer, ['role' => 'viewer']);

        $this->actingAs($viewer)->post('/sites/'.$this->site->id.'/errors/resolve', ['hash' => str_repeat('a', 64)])->assertForbidden();
    }

    public function test_performance_lists_the_worst_pages_first_and_compares(): void
    {
        $this->measured('2026-10-12', '/fast', 1, 1);
        $this->measured('2026-10-20', '/fast', 10, 0);
        $this->measured('2026-10-21', '/slow', 0, 2);

        $report = $this->open('performance')['report'];

        $this->assertSame(['/slow', '/fast'], array_column($report['rows'], 'path'));
        $this->assertSame(50, $report['previous']['lcp']['good']);
        $this->assertSame(['date' => '2026-10-21', 'lcp' => 0, 'inp' => null, 'cls' => null], $report['series'][3]);
        $csv = $this->actingAs($this->owner)->get('/sites/'.$this->site->id.'/performance/export?from=2026-10-18&to=2026-10-24')->streamedContent();
        $this->assertStringContainsString('/slow', $csv);
    }

    public function test_the_home_says_what_is_new(): void
    {
        $this->broken('2026-10-23', '/gone');
        $this->failed('2026-10-23', 'Boom');
        $this->measured('2026-10-23', '/slow', 0, 4);

        $signals = $this->actingAs($this->owner)->get('/sites/'.$this->site->id)->assertOk()->viewData('page')['props']['signals'];

        $this->assertSame(['errors', 'broken-links', 'performance'], array_column($signals, 'key'));

        $this->site->update(['track_404' => false, 'track_errors' => false, 'track_vitals' => false]);
        $this->assertSame([], $this->actingAs($this->owner)->get('/sites/'.$this->site->id)->viewData('page')['props']['signals']);
    }
}
