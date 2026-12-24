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
use App\Analytics\Aggregation\EventPropertyStats;
use App\Analytics\InstanceHealth;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Tests\TestCase;

/** An event that cannot be counted is set aside: the others, of every site, are still consolidated. */
class AggregationQuarantineTest extends TestCase
{
    use RefreshDatabase;

    private function event(Website $site, string $path): int
    {
        return DB::table('events')->insertGetId(['website_id' => $site->id, 'received_at' => now('UTC'), 'event_type' => 1, 'path' => $path, 'consent_given' => true, 'tracking_mode' => 'pageviews']);
    }

    private function refuse(string ...$paths): void
    {
        $this->app->bind(EventPropertyStats::class, fn () => new class($paths) extends EventPropertyStats
        {
            public function __construct(private array $refused) {}

            public function ingest(object $event, object $site, string $date): void
            {
                if (in_array($event->path, $this->refused, true)) {
                    throw new RuntimeException('Cannot count this event.');
                }
            }
        });
    }

    public function test_one_bad_event_does_not_stop_the_consolidation_of_the_others(): void
    {
        Exceptions::fake();
        $first = Website::factory()->create();
        $second = Website::factory()->create();
        $this->event($first, '/a');
        $bad = $this->event($first, '/bad');
        $this->event($second, '/b');
        $this->refuse('/bad');

        app(Aggregator::class)->run();

        $this->assertSame(2, (int) DB::table('stats_daily')->sum('pageviews'));
        $this->assertNull(DB::table('events')->where('id', $bad)->value('processed_at'));
        $this->assertSame([$bad], app(InstanceHealth::class)->get('aggregate_quarantine')['ids']);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_an_event_set_aside_is_tried_again_after_an_update(): void
    {
        Exceptions::fake();
        $site = Website::factory()->create();
        $bad = $this->event($site, '/bad');
        $this->refuse('/bad');
        app(Aggregator::class)->run();
        $this->refuse();
        app(Aggregator::class)->run();
        $this->assertNull(DB::table('events')->where('id', $bad)->value('processed_at'));

        config(['perysee.version' => '999.0.0']);
        app(Aggregator::class)->run();

        $this->assertNotNull(DB::table('events')->where('id', $bad)->value('processed_at'));
    }

    public function test_a_failure_shared_by_many_events_stops_the_pass_instead_of_setting_all_aside(): void
    {
        Exceptions::fake();
        $site = Website::factory()->create();
        for ($i = 0; $i < 15; $i++) {
            $this->event($site, '/bad');
        }
        $this->refuse('/bad');

        $this->expectException(RuntimeException::class);
        app(Aggregator::class)->run();
    }
}
