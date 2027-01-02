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
use App\Analytics\Aggregation\Quarantine;
use App\Analytics\Ingestion\Dimensions;
use App\Analytics\Reporting\Filters;
use App\Models\Website;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\TestCase;

/** What the database refuses to store must cost one event at most, never the consolidation of every site. */
class AggregationDataErrorTest extends TestCase
{
    use RefreshDatabase;

    private const LONGEST = 100;

    private function event(Website $site, array $values = []): int
    {
        return DB::table('events')->insertGetId($values + ['website_id' => $site->id, 'received_at' => now('UTC')->subMinute(), 'event_type' => 1, 'path' => '/', 'consent_given' => true]);
    }

    public function test_long_campaign_parts_are_shortened_when_collected(): void
    {
        // Each part is accepted at 100 characters, and JSON writes a quote or a line separator with more than one.
        foreach (['"', "\u{2028}", 'é'] as $character) {
            $long = str_repeat($character, self::LONGEST);
            $values = app(Dimensions::class)->values(['mode' => 'pageviews', 'utm_source' => 'a'.$long, 'utm_medium' => 'b'.$long, 'utm_campaign' => 'c'.$long], Request::create('/'));

            $json = app(Filters::class)->values((object) ($values + ['path' => '/', 'geo_available' => false, 'event_type' => 1]))['campaign'];
            $this->assertLessThanOrEqual(512, mb_strlen($json));
        }
        $plain = str_repeat('z', self::LONGEST);
        $this->assertSame($plain, app(Dimensions::class)->values(['mode' => 'pageviews', 'utm_campaign' => $plain], Request::create('/'))['utm_campaign']);
    }

    public function test_events_already_stored_with_long_campaign_parts_are_consolidated(): void
    {
        $site = Website::factory()->create();
        $long = str_repeat('"', self::LONGEST);
        $this->event($site, ['dimensions_available' => true, 'utm_source' => $long, 'utm_medium' => $long, 'utm_campaign' => $long]);

        $this->assertSame(1, app(Aggregator::class)->run());

        foreach (['stats_dimension_daily' => 'dimension_value', 'stats_segment_daily' => 'campaign'] as $table => $column) {
            $value = DB::table($table)->whereNotNull($column)->when($table === 'stats_dimension_daily', fn ($query) => $query->where('dimension_type', 'campaign'))->value($column);
            $this->assertNotNull($value, $table);
            $this->assertLessThanOrEqual(512, mb_strlen($value), $table);
        }
    }

    public function test_an_event_whose_counters_are_refused_is_set_aside_and_the_others_are_counted(): void
    {
        $site = Website::factory()->create();
        $ids = [];
        foreach (range(1, 20) as $i) {
            $ids[$i] = $this->event($site, ['path' => $i === 13 ? '/refused' : '/p'.$i]);
        }
        // Refused at the grouped write, after every event of the batch was read without trouble.
        DB::listen(function ($query): void {
            if (str_starts_with($query->sql, 'insert') && str_contains($query->sql, 'stats_dimension_daily') && in_array('/refused', $query->bindings, true)) {
                $error = new PDOException('Data too long');
                $error->errorInfo = ['22001', 1406, 'Data too long'];
                throw new QueryException('testing', $query->sql, $query->bindings, $error);
            }
        });

        $this->assertSame(19, app(Aggregator::class)->run(500, 15));

        $this->assertSame([$ids[13]], DB::table('events')->where('processed_at', Quarantine::MARK)->pluck('id')->all());
        $this->assertSame(0, DB::table('events')->whereNull('processed_at')->count());
        $this->assertSame(19, (int) DB::table('stats_daily')->sum('pageviews'));
    }

    public function test_a_campaign_that_fits_its_column_is_counted_as_it_was_before(): void
    {
        // Counted in full by the earlier version: shortening it now would look for a counter that does not exist.
        $quotes = str_repeat('"', 80);
        $values = app(Dimensions::class)->values(['mode' => 'pageviews', 'utm_campaign' => $quotes], Request::create('/'));
        $this->assertSame($quotes, $values['utm_campaign']);

        $json = app(Filters::class)->values((object) ($values + ['path' => '/', 'geo_available' => false, 'event_type' => 1]))['campaign'];
        $this->assertSame(json_encode(['source' => null, 'medium' => null, 'campaign' => $quotes], JSON_UNESCAPED_UNICODE), $json);
    }

    public function test_an_earlier_event_of_a_session_whose_segment_counter_is_gone_does_not_stop_consolidation(): void
    {
        $site = Website::factory()->create(['tracking_mode' => 'sessions']);
        $session = ['session_key' => str_repeat('a', 64), 'tracking_mode' => 'sessions'];
        $this->event($site, $session + ['received_at' => now('UTC')->subMinute()]);
        app(Aggregator::class)->run();
        DB::table('stats_segment_daily')->delete();
        DB::table('stats_segment_hourly')->delete();
        $this->event($site, $session + ['received_at' => now('UTC')->subMinutes(2), 'path' => '/earlier']);

        $this->assertSame(1, app(Aggregator::class)->run());

        $this->assertSame(0, DB::table('events')->whereNull('processed_at')->count());
        $this->assertSame(0, DB::table('events')->where('processed_at', Quarantine::MARK)->count());
        $this->assertSame(1, (int) DB::table('stats_segment_daily')->sum('sessions'));
    }

    public function test_an_event_that_cannot_move_a_counter_is_set_aside_and_other_sites_are_counted(): void
    {
        $site = Website::factory()->create(['tracking_mode' => 'sessions']);
        $other = Website::factory()->create();
        $session = ['session_key' => str_repeat('b', 64), 'tracking_mode' => 'sessions'];
        $this->event($site, $session + ['received_at' => now('UTC')->subMinute()]);
        app(Aggregator::class)->run();
        DB::table('stats_dimension_daily')->where('dimension_type', 'entry_path')->delete();
        $earlier = $this->event($site, $session + ['received_at' => now('UTC')->subMinutes(2), 'path' => '/earlier']);
        $this->event($other);

        app(Aggregator::class)->run();

        $this->assertSame([$earlier], DB::table('events')->where('processed_at', Quarantine::MARK)->pluck('id')->all());
        $this->assertSame(0, DB::table('events')->whereNull('processed_at')->count());
        $this->assertSame(1, (int) DB::table('stats_daily')->where('website_id', $other->id)->sum('pageviews'));
    }

    public function test_an_event_without_its_site_is_set_aside_and_other_sites_are_counted(): void
    {
        $other = Website::factory()->create();
        $orphan = $this->event($other, ['website_id' => $other->id + 1000]);
        $this->event($other);

        $this->assertSame(2, app(Aggregator::class)->run());

        $this->assertSame([$orphan], DB::table('events')->where('processed_at', Quarantine::MARK)->pluck('id')->all());
        $this->assertSame(0, DB::table('events')->whereNull('processed_at')->count());
    }
}
