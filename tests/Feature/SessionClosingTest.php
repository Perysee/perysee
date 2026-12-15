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
use App\Analytics\Reporting\PeriodResolver;
use App\Analytics\Reporting\Reports;
use App\Installation\InstallationState;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Entry and exit pages and engaged sessions (sessions mode). The entry is counted by the aggregator with the first
 * pageview of a session; the exit and the engagement once the session has been idle for 30 minutes, by
 * perysee:close-sessions, in the day and hour the session started.
 */
class SessionClosingTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    private int $id = 0;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->site = Website::factory()->create(['tracking_mode' => 'sessions', 'timezone' => 'Europe/Paris']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pageview(string $session, string $path, string $at, ?Website $site = null): void
    {
        $site ??= $this->site;
        DB::table('events')->insert(['website_id' => $site->id, 'received_at' => $at.'.000', 'event_type' => 1, 'path' => $path, 'tracking_mode' => $site->tracking_mode, 'session_key' => $site->tracking_mode === 'sessions' ? $session : null, 'consent_given' => true]);
    }

    private function event(string $session, string $name, string $at): void
    {
        DB::table('events')->insert(['website_id' => $this->site->id, 'received_at' => $at.'.000', 'event_type' => 2, 'event_name' => $name, 'path' => '/', 'tracking_mode' => 'sessions', 'session_key' => $session, 'consent_given' => true]);
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'UTC'));
    }

    private function aggregate(): void
    {
        app(Aggregator::class)->run();
    }

    private function close(): void
    {
        $this->artisan('perysee:close-sessions')->assertSuccessful();
    }

    /** @return array<string, int> */
    private function dimension(string $type, ?Website $site = null): array
    {
        return DB::table('stats_dimension_daily')->where('website_id', ($site ?? $this->site)->id)->where('dimension_type', $type)->where('metric_count', '>', 0)
            ->orderBy('dimension_value')->pluck('metric_count', 'dimension_value')->map(fn ($count) => (int) $count)->all();
    }

    private function engaged(string $table = 'stats_daily'): int
    {
        return (int) DB::table($table)->where('website_id', $this->site->id)->sum('engaged_sessions');
    }

    public function test_the_entry_is_the_first_page_of_each_session(): void
    {
        $this->pageview('a', '/home', '2026-12-01 10:00:00');
        $this->pageview('a', '/pricing', '2026-12-01 10:02:00');
        $this->pageview('b', '/blog/post', '2026-12-01 10:05:00');
        $this->at('2026-12-01 10:06:00');
        $this->aggregate();

        $this->assertSame(['/blog/post' => 1, '/home' => 1], $this->dimension('entry_path'));
        $this->assertSame([], $this->dimension('exit_path'), 'No exit before 30 idle minutes.');
    }

    public function test_one_page_is_not_engaged_and_two_pages_are(): void
    {
        $this->pageview('single', '/a', '2026-12-01 10:00:00');
        $this->pageview('double', '/a', '2026-12-01 10:00:00');
        $this->pageview('double', '/b', '2026-12-01 10:03:00');
        $this->at('2026-12-01 10:05:00');
        $this->aggregate();
        $this->close();
        $this->assertSame(0, $this->engaged(), 'Nothing is closed before 30 idle minutes.');

        $this->at('2026-12-01 10:34:00');
        $this->close();

        $this->assertSame(1, $this->engaged());
        $this->assertSame(1, $this->engaged('stats_hourly'));
        $this->assertSame(['/a' => 1, '/b' => 1], $this->dimension('exit_path'));
        $this->assertSame(2, (int) DB::table('stats_daily')->where('website_id', $this->site->id)->sum('sessions'));
    }

    public function test_a_named_event_or_a_conversion_engages_a_one_page_session(): void
    {
        $this->pageview('clicked', '/a', '2026-12-01 10:00:00');
        $this->event('clicked', 'signup', '2026-12-01 10:01:00');
        $this->pageview('converted', '/a', '2026-12-01 10:00:00');
        $this->pageview('lost', '/missing', '2026-12-01 10:00:00');
        $this->event('lost', 'not_found', '2026-12-01 10:00:01');
        $this->at('2026-12-01 10:02:00');
        $this->aggregate();
        DB::table('goal_sessions')->insert(['website_id' => $this->site->id, 'goal_id' => 1, 'version' => 1, 'session_key' => 'converted', 'hits' => 1, 'converted_at' => '2026-12-01 10:00:30.000', 'last_hit_at' => '2026-12-01 10:00:30.000']);

        $this->at('2026-12-01 11:00:00');
        $this->close();

        $this->assertSame(2, $this->engaged(), 'A page that was not found is no engagement.');
    }

    public function test_the_exit_is_counted_once_however_often_the_tick_runs(): void
    {
        $this->pageview('a', '/a', '2026-12-01 10:00:00');
        $this->at('2026-12-01 10:01:00');
        $this->aggregate();
        $this->at('2026-12-01 10:31:00');
        $this->close();
        $this->close();
        $this->at('2026-12-01 10:36:00');
        $this->close();

        $this->assertSame(['/a' => 1], $this->dimension('exit_path'));
        $this->assertNotNull(DB::table('measured_sessions')->value('closed_at'));
    }

    public function test_a_late_event_that_starts_the_session_earlier_moves_its_entry(): void
    {
        $this->pageview('a', '/second', '2026-12-01 10:05:00');
        $this->at('2026-12-01 10:06:00');
        $this->aggregate();
        $this->pageview('a', '/first', '2026-12-01 10:00:00');
        $this->aggregate();

        $this->assertSame(['/first' => 1], $this->dimension('entry_path'));
        $this->at('2026-12-01 10:40:00');
        $this->close();
        $this->assertSame(['/second' => 1], $this->dimension('exit_path'));
        $this->assertSame(1, $this->engaged());
    }

    public function test_a_session_resumed_after_closing_counts_as_a_new_one(): void
    {
        $this->pageview('a', '/a', '2026-12-01 10:00:00');
        $this->at('2026-12-01 10:01:00');
        $this->aggregate();
        $this->at('2026-12-01 10:31:00');
        $this->close();

        $this->pageview('a', '/b', '2026-12-01 11:00:00');
        $this->at('2026-12-01 11:01:00');
        $this->aggregate();
        $this->at('2026-12-01 11:35:00');
        $this->close();

        $this->assertSame(2, (int) DB::table('stats_daily')->where('website_id', $this->site->id)->sum('sessions'));
        $this->assertSame(['/a' => 1, '/b' => 1], $this->dimension('entry_path'));
        $this->assertSame(['/a' => 1, '/b' => 1], $this->dimension('exit_path'));
        $this->assertSame(0, $this->engaged(), 'Two one-page sessions, not one of two pages.');
    }

    public function test_a_session_waits_while_older_events_are_still_unprocessed(): void
    {
        $this->pageview('a', '/a', '2026-12-01 10:00:00');
        $this->at('2026-12-01 10:01:00');
        $this->aggregate();
        $this->pageview('a', '/b', '2026-12-01 10:10:00');

        $this->at('2026-12-01 10:35:00');
        $this->close();
        $this->assertSame([], $this->dimension('exit_path'));

        $this->aggregate();
        $this->at('2026-12-01 10:41:00');
        $this->close();
        $this->assertSame(['/b' => 1], $this->dimension('exit_path'));
        $this->assertSame(1, $this->engaged());
    }

    public function test_a_session_is_counted_in_the_local_day_it_started(): void
    {
        $this->pageview('night', '/a', '2026-12-01 22:50:00');
        $this->pageview('night', '/b', '2026-12-01 23:10:00');
        $this->at('2026-12-01 23:11:00');
        $this->aggregate();
        $this->at('2026-12-01 23:45:00');
        $this->close();

        $this->assertSame(1, (int) DB::table('stats_daily')->where('website_id', $this->site->id)->where('stat_date', '2026-12-01')->value('engaged_sessions'));
        $this->assertSame('2026-12-01', DB::table('stats_dimension_daily')->where('dimension_type', 'exit_path')->value('stat_date'));
        $this->assertSame(1, (int) DB::table('stats_hourly')->where('website_id', $this->site->id)->where('bucket_start', '2026-12-01 22:00:00')->value('engaged_sessions'));
    }

    public function test_sessions_open_before_the_measurement_and_deleted_sites_are_closed_without_figures(): void
    {
        DB::table('measured_sessions')->insert(['website_id' => $this->site->id, 'session_key' => 'old', 'first_seen_at' => '2026-12-01 09:00:00.000', 'last_seen_at' => '2026-12-01 09:10:00.000']);
        $deleting = Website::factory()->create(['tracking_mode' => 'sessions']);
        $this->pageview('gone', '/a', '2026-12-01 10:00:00', $deleting);
        $this->pageview('gone', '/b', '2026-12-01 10:01:00', $deleting);
        $this->at('2026-12-01 10:02:00');
        $this->aggregate();
        $deleting->forceFill(['deleting_at' => now()])->save();

        $this->at('2026-12-01 11:00:00');
        $this->close();

        $this->assertSame(0, DB::table('measured_sessions')->whereNull('closed_at')->count());
        $this->assertSame(0, (int) DB::table('stats_daily')->sum('engaged_sessions'));
        $this->assertSame([], $this->dimension('exit_path'));
        $this->assertSame([], $this->dimension('exit_path', $deleting));
    }

    public function test_the_start_of_the_measurement_is_noted_once_per_site(): void
    {
        $this->pageview('a', '/a', '2026-12-01 10:00:00');
        $this->at('2026-12-01 10:01:00');
        $this->aggregate();
        $this->at('2026-12-01 10:31:00');
        $this->close();
        $this->pageview('b', '/a', '2026-12-02 10:00:00');
        $this->at('2026-12-02 10:01:00');
        $this->aggregate();
        $this->at('2026-12-02 10:31:00');
        $this->close();

        $notes = DB::table('continuity_log')->where('website_id', $this->site->id)->where('kind', 'measurement_start')->get();
        $this->assertCount(1, $notes);
        $this->assertSame('note', $notes[0]->severity);
        $this->assertSame('sessions', $notes[0]->scope);
        $this->assertSame('2026-12-01', $notes[0]->data_from);
    }

    public function test_pageviews_mode_has_no_entry(): void
    {
        $site = Website::factory()->create(['tracking_mode' => 'pageviews']);
        $this->pageview('x', '/a', '2026-12-01 10:00:00', $site);
        $this->at('2026-12-01 10:01:00');
        $this->aggregate();

        $this->assertSame([], $this->dimension('entry_path', $site));
        $this->assertSame(0, DB::table('measured_sessions')->count());
    }

    public function test_an_idle_run_costs_one_read_and_the_limit_is_checked(): void
    {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->close();
        $this->assertSame(1, $queries);

        $this->artisan('perysee:close-sessions --limit=0')->assertFailed();
    }

    private function closedDay(): void
    {
        $this->pageview('a', '/home', '2026-12-01 10:00:00');
        $this->pageview('a', '/pricing', '2026-12-01 10:02:00');
        $this->pageview('b', '/home', '2026-12-01 10:05:00');
        $this->at('2026-12-01 10:06:00');
        $this->aggregate();
        $this->at('2026-12-01 11:00:00');
        $this->close();
    }

    public function test_the_reports_read_entries_exits_and_engaged_sessions(): void
    {
        $this->closedDay();
        $owner = User::factory()->create();
        $this->site->members()->attach($owner, ['role' => 'owner']);
        $query = '?from=2026-12-01&to=2026-12-01';

        $this->actingAs($owner)->get('/sites/'.$this->site->id.'/pages'.$query.'&dimension=entry_path')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('dimension', 'entry_path')->where('dimensionReport.total', 2)->where('dimensionReport.data.0.value', '/home')->where('report.totals.engaged_sessions', 1));
        $this->actingAs($owner)->get('/sites/'.$this->site->id.'/pages'.$query.'&dimension=exit_path')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('dimensionReport.total', 2)->where('dimensionReport.series.0.sessions', 2)->where('dimensionReport.series.0.pageviews', 0));
        $this->actingAs($owner)->get('/sites/'.$this->site->id.'/pages'.$query.'&dimension=country')->assertSessionHasErrors('dimension');
        $this->actingAs($owner)->get('/sites/'.$this->site->id.'/pages'.$query.'&dimension=entry_path&filters[country][]=FR')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('dimensionReport.total', 0)->where('report.totals.engaged_sessions', null));
    }

    public function test_the_read_api_serves_entry_and_exit_pages_as_sessions(): void
    {
        $this->closedDay();
        [, $secret] = ApiToken::issue($this->site, null, 'Test', ['overview', 'pages'], 300, null);
        $auth = ['Authorization' => 'Bearer '.$secret];

        $entries = $this->getJson('/api/v1/dimensions/entry_path?from=2026-12-01&to=2026-12-01', $auth)->assertOk();
        $this->assertSame([['value' => '/home', 'count' => 2]], $entries->json('data.rows'));
        $this->assertSame([['date' => '2026-12-01', 'sessions' => 2]], $entries->json('data.series'));
        $this->getJson('/api/v1/overview?from=2026-12-01&to=2026-12-01', $auth)->assertOk()->assertJsonPath('data.totals.engaged_sessions', 1);
    }

    public function test_engaged_sessions_are_unavailable_without_session_measurement(): void
    {
        $site = Website::factory()->create(['tracking_mode' => 'pageviews']);
        $this->pageview('x', '/a', '2026-12-01 10:00:00', $site);
        $this->at('2026-12-01 10:01:00');
        $this->aggregate();

        $period = app(PeriodResolver::class)->fromRange($site, '2026-12-01', '2026-12-01');
        $this->assertNull(app(Reports::class)->overview($site, $period)['totals']['engaged_sessions']);
    }
}
