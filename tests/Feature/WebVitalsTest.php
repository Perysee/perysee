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

use App\Analytics\Ingestion\VitalStats;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use App\Support\Ui;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WebVitalsTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 10, 24)->setTime(12, 0));
        $this->site = Website::factory()->create(['domain' => 'shop.example', 'allowed_domains' => ['shop.example'], 'track_vitals' => true, 'consent_required' => true]);
    }

    private function send(array $changes = [], string $origin = 'https://shop.example')
    {
        $payload = array_merge(['site' => $this->site->public_id, 'host' => 'shop.example', 'path' => '/cart', 'consent' => true, 'lcp' => 'g', 'cls' => 'p'], $changes);

        return $this->call('POST', '/api/vitals', server: ['CONTENT_TYPE' => 'text/plain', 'HTTP_ORIGIN' => $origin], content: json_encode($payload));
    }

    public function test_a_page_view_adds_its_grades_to_the_day_of_the_page(): void
    {
        $this->send()->assertNoContent();
        $this->send(['lcp' => 'm', 'inp' => 'g'])->assertNoContent();

        $row = DB::table('stats_vital_daily')->where('website_id', $this->site->id)->sole();
        $this->assertSame(['/cart', 1, 1, 0, 1, 0, 0, 0, 0, 2], [$row->path, (int) $row->lcp_good, (int) $row->lcp_mid, (int) $row->lcp_poor, (int) $row->inp_good, (int) $row->inp_mid, (int) $row->inp_poor, (int) $row->cls_good, (int) $row->cls_mid, (int) $row->cls_poor]);
        // Nothing is stored as an event: the figures of the reports are untouched.
        $this->assertSame(0, DB::table('events')->count());
    }

    public function test_what_the_collector_refuses_is_refused_here_too(): void
    {
        $this->send(origin: 'https://elsewhere.example')->assertForbidden();
        $this->send(['consent' => false])->assertForbidden();
        $this->send(['lcp' => 'fast'])->assertStatus(422);
        $this->send(['lcp' => null, 'cls' => null])->assertStatus(422);
        $this->site->update(['excluded_paths' => ['/cart*']]);
        $this->send()->assertForbidden();
        $this->site->update(['excluded_paths' => null, 'track_vitals' => false]);
        $this->send()->assertForbidden();
        $this->assertSame(0, DB::table('stats_vital_daily')->count());
    }

    public function test_the_pages_of_a_day_are_bounded(): void
    {
        for ($i = 0; $i < VitalStats::MAX_PAGES; $i++) {
            DB::table('stats_vital_daily')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-10-24', 'path_hash' => hash('sha256', '/p'.$i), 'path' => '/p'.$i]);
        }
        $this->send(['path' => '/one-more'])->assertNoContent();
        $this->send(['path' => '/and-another'])->assertNoContent();

        $this->assertSame(2, (int) DB::table('stats_vital_daily')->where('path', VitalStats::OTHER)->value('lcp_good'));
    }

    public function test_old_days_leave_when_a_new_day_starts(): void
    {
        DB::table('stats_vital_daily')->insert(['website_id' => $this->site->id, 'stat_date' => '2019-01-01', 'path_hash' => hash('sha256', '/old'), 'path' => '/old']);
        $this->send()->assertNoContent();
        $this->assertSame(['/cart'], DB::table('stats_vital_daily')->pluck('path')->all());
    }

    public function test_the_option_adds_the_attribute_and_the_report_rates_each_page(): void
    {
        $this->assertSame('true', Ui::snippetAttributes($this->site)['data-vitals']);
        foreach (['g', 'g', 'g', 'p'] as $grade) {
            $this->send(['lcp' => $grade, 'cls' => 'p']);
        }
        $owner = User::factory()->create();
        $this->site->members()->attach($owner, ['role' => 'owner']);

        $this->actingAs($owner)->get('/sites/'.$this->site->id.'/performance?from=2026-10-01&to=2026-10-24')->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'sites.performance')->where('report.rows.0.path', '/cart')->where('report.rows.0.views', 4)
            ->where('report.rows.0.lcp.rating', 'good')->where('report.rows.0.lcp.good', 75)->where('report.rows.0.cls.rating', 'poor')->where('report.rows.0.inp', null)
            ->where('report.all.lcp.measured', 4));
        $this->actingAs(User::factory()->create())->get('/sites/'.$this->site->id.'/performance')->assertForbidden();
    }
}
