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
use App\Analytics\Aggregation\JsErrorStats;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use App\Support\Ui;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class JsErrorsTest extends TestCase
{
    use RefreshDatabase;

    private function failed(Website $site, array $props, string $path = '/', ?string $browser = 'Firefox', string $time = '2026-10-24 10:00:00'): void
    {
        DB::table('events')->insert(['website_id' => $site->id, 'received_at' => $time, 'event_type' => 2, 'event_name' => 'js_error', 'path' => $path, 'browser_name' => $browser, 'event_props' => json_encode($props), 'consent_given' => true]);
    }

    public function test_an_error_is_counted_with_its_page_and_browser(): void
    {
        $site = Website::factory()->create();
        $error = ['message' => 'TypeError: x is undefined', 'at' => 'app.js:12'];
        $this->failed($site, $error, '/cart');
        $this->failed($site, $error, '/cart');
        $this->failed($site, $error, '/pay', 'Safari');
        $this->failed($site, ['message' => 'ReferenceError: y']);

        app(Aggregator::class)->run();

        $rows = DB::table('stats_js_error_daily')->where('website_id', $site->id)->orderByDesc('metric_count')->orderBy('message')->get()
            ->map(fn (object $row): array => [$row->message, $row->source, $row->path, $row->browser, (int) $row->metric_count])->all();
        $this->assertSame([
            ['TypeError: x is undefined', 'app.js:12', '/cart', 'Firefox', 2],
            ['ReferenceError: y', '', '/', 'Firefox', 1],
            ['TypeError: x is undefined', 'app.js:12', '/pay', 'Safari', 1],
        ], $rows);
    }

    public function test_the_errors_of_a_day_are_bounded_and_the_rest_is_counted_together(): void
    {
        $site = Website::factory()->create();
        for ($i = 0; $i < JsErrorStats::MAX_ROWS + 2; $i++) {
            $this->failed($site, ['message' => 'Error '.$i]);
        }

        app(Aggregator::class)->run(1000);

        $rows = DB::table('stats_js_error_daily')->where('website_id', $site->id);
        $this->assertSame(JsErrorStats::MAX_ROWS + 1, (clone $rows)->count());
        $this->assertSame(2, (int) (clone $rows)->where('message', JsErrorStats::OTHER)->value('metric_count'));
    }

    public function test_the_option_is_off_by_default_and_adds_the_attribute_of_the_snippet(): void
    {
        $site = Website::factory()->create();
        $this->assertFalse((bool) $site->fresh()->track_errors);
        $this->assertArrayNotHasKey('data-errors', Ui::snippetAttributes($site->fresh()));
        $site->update(['track_errors' => true]);
        $this->assertSame('true', Ui::snippetAttributes($site->fresh())['data-errors']);
    }

    public function test_the_report_groups_an_error_across_days_pages_and_browsers(): void
    {
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $owner = User::factory()->create();
        $site = Website::factory()->create();
        $site->members()->attach($owner, ['role' => 'owner']);
        $error = ['message' => 'TypeError: x is undefined', 'at' => 'app.js:12'];
        $this->failed($site, $error, '/cart', 'Firefox', '2026-10-20 10:00:00');
        $this->failed($site, $error, '/cart', 'Safari');
        $this->failed($site, $error, '/pay', 'Safari');
        app(Aggregator::class)->run();
        $range = '?from=2026-10-01&to=2026-10-31';

        $this->actingAs($owner)->get('/sites/'.$site->id.'/errors'.$range)->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'sites.errors')->where('report.total', 3)->where('report.rows.0.count', 3)
            ->where('report.rows.0.first', '2026-10-20')->where('report.rows.0.last', '2026-10-24')
            ->where('report.rows.0.page', '/cart')->where('report.rows.0.pages', 2)->where('report.rows.0.browsers', ['Firefox', 'Safari']));
        $this->assertStringContainsString('app.js:12', $this->actingAs($owner)->get('/sites/'.$site->id.'/errors/export'.$range)->streamedContent());
        $this->actingAs(User::factory()->create())->get('/sites/'.$site->id.'/errors')->assertForbidden();
    }
}
