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

use App\Analytics\Aggregation\DimensionCounters;
use App\Analytics\Aggregation\Segments;
use App\Analytics\Maintenance\RetentionPurge;
use App\Analytics\Reporting\JourneyReports;
use App\Analytics\Reporting\SegmentReports;
use App\Models\Website;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\QueryPlan;
use Tests\TestCase;

/** The plans of the queries that run on a schedule, on a database large enough for the optimizer to choose. */
class QueryPlanTest extends TestCase
{
    use DatabaseMigrations, QueryPlan;

    private const DAYS = 200;

    private const PER_DAY = 40;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        if (! in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Query plans are checked on MariaDB.');
        }
        Carbon::setTestNow('2026-12-20 12:00:00');
        $this->site = Website::factory()->create(['timezone' => 'UTC']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** The day `$ago` days before now. */
    private function day(int $ago): string
    {
        return now('UTC')->subDays($ago)->toDateString();
    }

    /** @param  callable(int $day, int $row): array<string, mixed>  $row */
    private function fill(string $table, callable $row, int $days = self::DAYS, int $perDay = self::PER_DAY): void
    {
        $rows = [];
        for ($day = 0; $day < $days; $day++) {
            for ($i = 0; $i < $perDay; $i++) {
                $rows[] = $row($day, $i);
            }
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table($table)->insert($chunk);
        }
        DB::statement('ANALYZE TABLE '.$table);
    }

    private function seedSegments(string $table): void
    {
        $this->fill($table, fn (int $day, int $i): array => ['website_id' => $this->site->id, 'stat_date' => $this->day($day), 'bucket_start' => $this->day($day).' 00:00:00', 'segment_hash' => hash('sha256', 'segment-'.$i), 'dimensions' => '{}', 'pageviews' => 1]);
    }

    private function event(int $day, int $second, ?string $session = null): array
    {
        return ['website_id' => $this->site->id, 'received_at' => now('UTC')->subDays($day)->startOfDay()->addSeconds($second), 'event_type' => 1, 'path' => '/p', 'session_key' => $session, 'consent_given' => true, 'processed_at' => now('UTC')];
    }

    public function test_dimension_counters_read_only_the_days_and_types_of_the_batch(): void
    {
        $this->fill('stats_dimension_daily', fn (int $day, int $i): array => ['website_id' => $this->site->id, 'stat_date' => $this->day($day), 'dimension_type' => 'path', 'dimension_hash' => hash('sha256', '/p'.$i), 'dimension_value' => '/p'.$i, 'metric_count' => 1]);

        $this->assertBoundedReads(['stats_dimension_daily'], 5, function (): void {
            $counters = new DimensionCounters;
            $counters->add($this->site->id, $this->day(0), 'path', '/p1');
            $counters->flush();
        });
    }

    public function test_segment_counters_read_only_the_buckets_of_the_batch(): void
    {
        $this->seedSegments('stats_segment_daily');
        $this->seedSegments('stats_segment_hourly');
        $event = (object) ['id' => 1, 'website_id' => $this->site->id, 'session_key' => null, ...array_fill_keys(['event_name', 'referrer_host', 'source_value', 'utm_source', 'utm_medium', 'utm_campaign', 'country_code', 'device_type', 'device_brand', 'browser_name'], null), 'received_at' => $this->day(0).' 00:10:00', 'event_type' => 1, 'path' => '/p', 'dimensions_available' => 0, 'geo_available' => 0];

        $this->assertBoundedReads(['stats_segment_daily', 'stats_segment_hourly'], self::PER_DAY, function () use ($event): void {
            $segments = app(Segments::class);
            $segments->begin(collect([$event]));
            $segments->ingest($event, $this->site);
            $segments->flush();
        });
    }

    public function test_aggregate_purges_read_only_the_expired_days(): void
    {
        foreach (['stats_segment_daily', 'stats_segment_hourly'] as $table) {
            $this->seedSegments($table);
        }
        $this->fill('stats_goal_daily', fn (int $day, int $i): array => ['website_id' => $this->site->id, 'goal_id' => 1, 'version' => 1, 'stat_date' => $this->day($day), 'bucket_start' => $this->day($day).' 00:00:00', 'segment_hash' => hash('sha256', 'segment-'.$i), 'dimensions' => '{}', 'hits' => 1]);
        foreach (['stats_vital_daily' => 'path_hash', 'stats_reading_daily' => 'path_hash'] as $table => $hash) {
            $this->fill($table, fn (int $day, int $i): array => ['website_id' => $this->site->id, 'stat_date' => $this->day($day), $hash => hash('sha256', 'p'.$i), 'path' => '/p'.$i]);
        }
        $this->fill('stats_crawler_daily', fn (int $day, int $i): array => ['website_id' => $this->site->id, 'stat_date' => $this->day($day), 'row_hash' => hash('sha256', 'p'.$i), 'bot' => 'GPTBot', 'path' => '/p'.$i]);
        $this->fill('stats_visitor_daily', fn (int $day): array => ['website_id' => $day + 1, 'stat_date' => $this->day($day % 200), 'visitors' => 1], 2000, 1);
        // Two of the two hundred days are older than the cutoff.
        $tables = ['stats_segment_daily', 'stats_segment_hourly', 'stats_goal_daily', 'stats_vital_daily', 'stats_reading_daily', 'stats_crawler_daily', 'stats_visitor_daily'];

        $this->assertBoundedReads($tables, self::PER_DAY * 3, function () use ($tables): void {
            app(RetentionPurge::class)->purge($tables, now('UTC')->subDays(self::DAYS - 4), 1000, 1);
        });
    }

    public function test_the_event_values_purge_reads_only_the_expired_days(): void
    {
        DB::table('analytics_state')->insert(['name' => 'stats_retention_days', 'value' => json_encode(self::DAYS - 4), 'updated_at' => now()]);
        $this->fill('stats_event_property_daily', fn (int $day, int $i): array => ['website_id' => $this->site->id, 'stat_date' => $this->day($day), 'event_name' => 'buy', 'prop_key' => 'plan', 'value_hash' => hash('sha256', 'v'.$i), 'prop_value' => 'v'.$i]);

        $this->assertBoundedReads(['stats_event_property_daily'], self::PER_DAY * 3, function (): void {
            $this->artisan('perysee:prune-event-values')->assertSuccessful();
        });
    }

    public function test_segment_coverage_reads_only_the_sessions_of_the_period(): void
    {
        $this->fill('measured_sessions', fn (int $day, int $i): array => ['website_id' => $this->site->id, 'session_key' => hash('sha256', $day.'-'.$i), 'first_seen_at' => $this->day($day).' 10:00:00', 'last_seen_at' => $this->day($day).' 10:00:00']);
        $period = ['from' => $this->day(1), 'to' => $this->day(0), 'start' => Carbon::parse($this->day(1)), 'end' => Carbon::parse($this->day(0))->addDay(), 'filters' => []];

        $this->assertBoundedReads(['measured_sessions'], self::PER_DAY * 3, function () use ($period): void {
            app(SegmentReports::class)->coverage($this->site, $period);
        });
    }

    public function test_a_journey_report_does_not_read_every_event_of_the_site(): void
    {
        $this->fill('events', fn (int $day, int $i): array => $this->event($day, $i, 'session-'.$i));

        $this->assertBoundedReads(['events'], 1, function (): void {
            app(JourneyReports::class)->request($this->site, ['kind' => 'funnel', 'from' => $this->day(1), 'to' => $this->day(0), 'filters' => []]);
        });
    }

    public function test_the_segment_rebuild_does_not_read_again_what_it_has_rebuilt(): void
    {
        $this->fill('events', fn (int $day, int $i): array => $this->event($day, $i));
        $segments = app(Segments::class);
        for ($i = 0; $i < 5; $i++) {
            $segments->rebuild(500);
        }
        DB::statement('ANALYZE TABLE events, segment_events');

        $this->assertBoundedReads(['events'], 1000, fn () => $segments->rebuild(500));
    }
}
