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

use App\Analytics\Reporting\PeriodResolver;
use App\Analytics\Reporting\VisitorReports;
use App\Installation\InstallationState;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DailyVisitorsTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 10, 24)->setTime(12, 0));
        $this->site = Website::factory()->create(['domain' => 'shop.example', 'allowed_domains' => ['shop.example'], 'consent_required' => true, 'track_visitors' => true, 'timezone' => 'UTC']);
    }

    private function visit(string $ip = '203.0.113.5', string $agent = 'Mozilla/5.0 Firefox/140.0', bool $consent = true)
    {
        $payload = ['v' => 1, 'site' => $this->site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => 'shop.example', 'path' => '/', 'consent' => $consent];

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(['Origin' => 'https://shop.example', 'User-Agent' => $agent])->postJson('/api/collect', $payload);
    }

    private function visitors(): int
    {
        return (int) DB::table('stats_visitor_daily')->where('website_id', $this->site->id)->sum('visitors');
    }

    public function test_a_visitor_counts_once_a_day_and_again_the_next(): void
    {
        $this->visit()->assertNoContent();
        $this->visit()->assertNoContent();
        $this->visit(ip: '203.0.113.6');
        $this->visit(agent: 'Mozilla/5.0 Safari/605');
        $this->assertSame(3, $this->visitors());

        $this->travel(1)->days();
        $this->visit();
        $this->assertSame(4, $this->visitors());
        // The address and the browser are nowhere: only a fingerprint that no salt of another day can rebuild.
        $this->assertStringNotContainsString('203.0.113', json_encode([DB::table('visitor_seen')->get(), DB::table('events')->get()]));
    }

    public function test_a_visit_sent_late_counts_on_the_day_it_happened(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 10, 25)->setTime(0, 5));
        $late = ['v' => 1, 'site' => $this->site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => 'shop.example', 'path' => '/', 'consent' => true, 'age' => 900];
        $this->withHeaders(['Origin' => 'https://shop.example', 'User-Agent' => 'Mozilla/5.0 Firefox/140.0']);

        $this->postJson('/api/collect', [$late, ['age' => 0] + $late])->assertNoContent();

        $this->assertSame(['2026-10-24', '2026-10-25'], DB::table('stats_visitor_daily')->orderBy('stat_date')->pluck('stat_date')->all());
    }

    public function test_salts_and_fingerprints_of_closed_days_are_destroyed(): void
    {
        $this->visit();
        $this->travel(3)->days();
        // A hit only counts: what is over is destroyed by the scheduled pass.
        $this->visit();
        $this->assertSame(2, DB::table('visitor_salts')->count());
        $this->artisan('perysee:prune-event-values')->assertSuccessful();

        $this->assertSame(['2026-10-27'], DB::table('visitor_salts')->pluck('stat_date')->all());
        $this->assertSame(1, DB::table('visitor_seen')->count());
        $this->travel(3)->days();
        $this->artisan('perysee:prune-event-values')->assertSuccessful();
        $this->assertSame([0, 0], [DB::table('visitor_seen')->count(), DB::table('visitor_salts')->count()]);
        $this->assertSame(2, $this->visitors());
    }

    public function test_nothing_is_counted_when_off_refused_or_a_robot(): void
    {
        $this->visit(consent: false)->assertForbidden();
        $this->visit(agent: 'Googlebot/2.1');
        $this->site->update(['track_visitors' => false]);
        $this->visit();

        $this->assertSame([0, 0, 0], [$this->visitors(), DB::table('visitor_seen')->count(), DB::table('visitor_salts')->count()]);
    }

    public function test_the_period_adds_up_the_days(): void
    {
        $this->visit();
        $this->travel(1)->days();
        $this->visit();
        $period = app(PeriodResolver::class)->fromRange($this->site, '2026-10-24', '2026-10-25');

        $report = app(VisitorReports::class)->report($this->site, $period);

        $this->assertSame(2, $report['total']);
        $this->assertSame([['date' => '2026-10-24', 'count' => 1], ['date' => '2026-10-25', 'count' => 1]], $report['series']);
        $this->site->update(['track_visitors' => false]);
        $this->assertNull(app(VisitorReports::class)->report($this->site->fresh(), $period));
    }
}
