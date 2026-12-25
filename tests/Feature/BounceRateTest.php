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
use App\Analytics\Reporting\BounceReports;
use App\Analytics\Reporting\PeriodResolver;
use App\Installation\InstallationState;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BounceRateTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->site = Website::factory()->create(['tracking_mode' => 'sessions', 'timezone' => 'UTC']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function visit(string $session, string $path, string $at, ?string $source = null): void
    {
        DB::table('events')->insert(['website_id' => $this->site->id, 'received_at' => $at.'.000', 'event_type' => 1, 'path' => $path, 'tracking_mode' => 'sessions', 'session_key' => $session, 'consent_given' => true, 'dimensions_available' => true, 'source_value' => $source]);
    }

    private function settle(string $now): array
    {
        Carbon::setTestNow(Carbon::parse($now, 'UTC'));
        app(Aggregator::class)->run();
        $this->artisan('perysee:close-sessions')->assertSuccessful();
        $period = app(PeriodResolver::class)->fromRange($this->site, '2026-12-01', '2026-12-02');

        $bounces = app(BounceReports::class);

        return $bounces->report($this->site, $period) + ['entries' => $bounces->by($this->site, $period, 'entry'), 'sources' => $bounces->by($this->site, $period, 'source')];
    }

    public function test_the_rate_is_the_share_of_closed_sessions_that_did_nothing_more(): void
    {
        $this->visit('one', '/a', '2026-12-01 10:00:00', 'google.com');
        $this->visit('two', '/a', '2026-12-01 10:00:00');
        $this->visit('two', '/b', '2026-12-01 10:01:00');
        $this->visit('three', '/c', '2026-12-02 09:00:00', 'google.com');
        // Still open: it must not count as a bounce yet.
        $this->visit('open', '/a', '2026-12-02 11:50:00');

        $report = $this->settle('2026-12-02 12:00:00');

        $this->assertSame(67, $report['rate']);
        $this->assertSame([['date' => '2026-12-01', 'rate' => 50], ['date' => '2026-12-02', 'rate' => 100]], $report['series']);
        $this->assertSame(['/a' => 50, '/c' => 100], $report['entries']);
        $this->assertSame(['Direct' => 0, 'google.com' => 100], $report['sources']);
        $this->assertNull($report['previous']);
    }

    public function test_without_a_closed_session_there_is_no_rate(): void
    {
        $this->assertNull($this->settle('2026-12-02 12:00:00')['rate']);
    }
}
