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

use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** What the scheduled purges must get through, however large the backlog and whatever else is waiting. */
class RetentionBacklogTest extends TestCase
{
    use RefreshDatabase;

    private function expiredEvents(Website $site, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('events')->insert(['website_id' => $site->id, 'received_at' => now('UTC')->subDays(200)->addSeconds($i), 'event_type' => 1, 'path' => '/', 'consent_given' => true, 'processed_at' => now('UTC')]);
        }
    }

    private function rows(Website $site, string $date): void
    {
        $base = ['website_id' => $site->id, 'stat_date' => $date];
        DB::table('stats_daily')->insert($base);
        DB::table('stats_vital_daily')->insert($base + ['path_hash' => str_repeat('a', 64), 'path' => '/']);
        DB::table('stats_reading_daily')->insert($base + ['path_hash' => str_repeat('a', 64), 'path' => '/']);
        DB::table('stats_crawler_daily')->insert($base + ['row_hash' => str_repeat('a', 64), 'bot' => 'GPTBot', 'path' => '/']);
        DB::table('stats_visitor_daily')->insert($base + ['visitors' => 1]);
    }

    private const DAILY = ['stats_daily', 'stats_vital_daily', 'stats_reading_daily', 'stats_crawler_daily', 'stats_visitor_daily'];

    public function test_one_pass_deletes_a_backlog_larger_than_a_batch(): void
    {
        $this->expiredEvents(Website::factory()->create(), 25);

        $this->artisan('perysee:prune-tracking', ['--limit' => 10])->expectsOutputToContain('Deleted 25 ')->assertSuccessful();

        $this->assertSame(0, DB::table('events')->count());
    }

    public function test_a_pass_without_time_left_stops_after_one_batch(): void
    {
        $this->expiredEvents(Website::factory()->create(), 25);

        $this->artisan('perysee:prune-tracking', ['--limit' => 10, '--budget' => 0])->assertSuccessful();

        $this->assertSame(15, DB::table('events')->count());
    }

    public function test_a_large_site_being_deleted_does_not_hold_back_the_purges(): void
    {
        $deleting = Website::factory()->create(['deleting_at' => now()]);
        $this->expiredEvents($deleting, 25);
        $other = Website::factory()->create();
        $this->rows($other, now('UTC')->subDays(1200)->toDateString());

        $this->artisan('perysee:maintenance', ['--limit' => 10])->assertSuccessful();

        $this->assertDatabaseHas('websites', ['id' => $deleting->id]);
        $this->assertSame(0, DB::table('stats_daily')->where('website_id', $other->id)->count());
    }

    public function test_the_statistics_of_a_silent_site_expire(): void
    {
        $site = Website::factory()->create();
        $this->rows($site, now('UTC')->subDays(1200)->toDateString());
        $this->rows($site, now('UTC')->toDateString());

        $this->artisan('perysee:maintenance')->assertSuccessful();

        foreach (self::DAILY as $table) {
            $this->assertSame(1, DB::table($table)->count(), $table);
        }
    }

    public function test_an_operator_can_purge_every_daily_counter(): void
    {
        $this->rows(Website::factory()->create(), now('UTC')->subDays(40)->toDateString());

        $this->artisan('perysee:purge', ['target' => 'stats', '--older-than' => '30d', '--force' => true, '--yes' => true])->assertSuccessful();

        foreach (self::DAILY as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }
}
