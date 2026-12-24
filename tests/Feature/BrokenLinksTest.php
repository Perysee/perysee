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
use App\Analytics\Aggregation\BrokenLinkStats;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BrokenLinksTest extends TestCase
{
    use RefreshDatabase;

    private function missing(Website $site, array $props, string $name = 'not_found'): void
    {
        DB::table('events')->insert(['website_id' => $site->id, 'received_at' => '2026-10-24 10:00:00', 'event_type' => 2, 'event_name' => $name, 'path' => '/', 'event_props' => json_encode($props), 'consent_given' => true]);
    }

    public function test_a_missing_address_is_counted_with_where_the_link_was(): void
    {
        $site = Website::factory()->create();
        $this->missing($site, ['path' => '/old', 'from' => '/blog']);
        $this->missing($site, ['path' => '/old', 'from' => '/blog']);
        $this->missing($site, ['path' => '/old', 'from' => 'partner.org']);
        $this->missing($site, ['path' => '/gone']);
        $this->missing($site, ['path' => '/not-a-404'], 'outbound');

        app(Aggregator::class)->run();

        $rows = DB::table('stats_broken_link_daily')->where('website_id', $site->id)->orderBy('path')->orderBy('source')->get()
            ->map(fn (object $row): array => [$row->path, $row->source, (int) $row->metric_count])->all();
        $this->assertSame([['/gone', '', 1], ['/old', '/blog', 2], ['/old', 'partner.org', 1]], $rows);
    }

    public function test_the_pairs_of_a_day_are_bounded_and_the_rest_is_counted_together(): void
    {
        $site = Website::factory()->create();
        for ($i = 0; $i < BrokenLinkStats::MAX_PAIRS + 3; $i++) {
            $this->missing($site, ['path' => '/p'.$i]);
        }

        app(Aggregator::class)->run(1000);

        $rows = DB::table('stats_broken_link_daily')->where('website_id', $site->id);
        $this->assertSame(BrokenLinkStats::MAX_PAIRS + 1, (clone $rows)->count());
        $this->assertSame(3, (int) (clone $rows)->where('path', BrokenLinkStats::OTHER)->value('metric_count'));
    }

    public function test_the_report_is_shown_to_the_members_of_the_site_and_exported(): void
    {
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $owner = User::factory()->create();
        $site = Website::factory()->create();
        $site->members()->attach($owner, ['role' => 'owner']);
        $this->missing($site, ['path' => '/old', 'from' => '=cmd']);
        app(Aggregator::class)->run();
        $range = '?from=2026-10-01&to=2026-10-31';

        $this->actingAs($owner)->get('/sites/'.$site->id.'/broken-links'.$range)->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'sites.broken-links')->where('report.total', 1)->where('report.rows.0.path', '/old')->where('report.rows.0.source', '=cmd'));
        $this->assertStringContainsString("'=cmd", $this->actingAs($owner)->get('/sites/'.$site->id.'/broken-links/export'.$range)->streamedContent());
        $this->actingAs(User::factory()->create())->get('/sites/'.$site->id.'/broken-links')->assertForbidden();
    }
}
