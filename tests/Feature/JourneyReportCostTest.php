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

use App\Analytics\Reporting\JourneyReports;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\QueryBudget;
use Tests\TestCase;

/** A calculation tick costs the same number of statements whatever the number of sessions in its batch. */
class JourneyReportCostTest extends TestCase
{
    use QueryBudget, RefreshDatabase;

    public function test_a_scan_tick_reads_and_writes_its_sessions_together(): void
    {
        $site = Website::factory()->create();
        $at = now('UTC')->subHours(2);
        for ($i = 0; $i < 120; $i++) {
            DB::table('events')->insert(['website_id' => $site->id, 'received_at' => $at->copy()->addSeconds($i), 'event_type' => 1, 'path' => '/p'.($i % 2), 'session_key' => 'session-'.($i % 60), 'consent_given' => true]);
        }
        $reports = app(JourneyReports::class);
        $report = $reports->request($site, ['kind' => 'funnel', 'from' => $at->toDateString(), 'to' => now('UTC')->toDateString(), 'filters' => []]);

        // Two ticks over the same sessions: the second one finds them stored and extends them.
        $this->assertQueryBudget(12, fn () => $reports->tick(60), 'first scan tick');
        $this->assertQueryBudget(12, fn () => $reports->tick(60), 'second scan tick');

        $sessions = DB::table('journey_report_sessions')->where('report_id', $report->id)->get();
        $this->assertCount(60, $sessions);
        $this->assertSame([2], $sessions->map(fn (object $row): int => count(json_decode($row->events, true)))->unique()->values()->all());
        $this->assertSame(120, (int) DB::table('journey_reports')->where('id', $report->id)->value('scanned'));
    }
}
