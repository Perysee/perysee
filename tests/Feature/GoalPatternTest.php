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
use App\Analytics\Aggregation\Goals;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Path goals by prefix and wildcard: the same count live and in the backfill, and exact goals unchanged. */
class GoalPatternTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private const PATHS = ['/thanks', '/thanks/', '/thanks/a', '/thanks/a/b', '/Thanks/a', '/thanksgiving', '/shop/thanks/a', '/50%off/x', '/50xoff/x', '/a_b/c', '/axb/c'];

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
    }

    private function site(): Website
    {
        $site = Website::factory()->create(['tracking_mode' => 'sessions']);
        $site->members()->attach($this->owner, ['role' => 'owner']);

        return $site;
    }

    private function pageviews(Website $site): void
    {
        foreach (self::PATHS as $i => $path) {
            DB::table('events')->insert(['website_id' => $site->id, 'received_at' => '2026-10-24 10:'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).':00', 'event_type' => 1, 'path' => $path, 'tracking_mode' => 'sessions', 'session_key' => 's'.$i,
                'country_code' => 'FR', 'geo_available' => true, 'device_type' => 'mobile', 'dimensions_available' => true, 'source_value' => 'direct', 'consent_given' => true]);
        }
    }

    private function define(Website $site, string $match, string $value): int
    {
        $this->post('/sites/'.$site->id.'/goals', ['name' => 'Thanks', 'type' => 'path', 'match' => $match, 'value' => $value])->assertSessionHasNoErrors()->assertRedirect();

        return (int) DB::table('goals')->where('website_id', $site->id)->latest('id')->value('id');
    }

    private function drain(): void
    {
        for ($i = 0; $i < 20 && app(Goals::class)->rebuild(3) > 0; $i++) {
        }
    }

    private function hits(Website $site): int
    {
        return (int) DB::table('stats_goal_daily')->where('website_id', $site->id)->sum('hits');
    }

    /** @return array<string, array{string, string, int}> */
    public static function patterns(): array
    {
        return [
            'prefix' => ['prefix', '/thanks/', 3],
            'prefix as a string' => ['prefix', '/thanks', 5],
            'wildcard' => ['wildcard', '/thanks/*', 2],
            'prefix with % in the path' => ['prefix', '/50%off', 1],
            'wildcard with _ in the path' => ['wildcard', '/a_b/*', 1],
            'exact' => ['exact', '/thanks/', 1],
        ];
    }

    #[DataProvider('patterns')]
    public function test_a_pattern_counts_the_same_live_and_in_the_backfill(string $match, string $value, int $expected): void
    {
        $live = $this->site();
        $this->define($live, $match, $value);
        $this->pageviews($live);
        app(Aggregator::class)->run();

        $past = $this->site();
        $this->pageviews($past);
        app(Aggregator::class)->run();
        $this->define($past, $match, $value);
        $this->drain();

        $this->assertSame($expected, $this->hits($live), 'live');
        $this->assertSame($expected, $this->hits($past), 'backfill');
    }

    public function test_a_goal_without_a_mode_stays_exact(): void
    {
        $site = $this->site();
        $this->post('/sites/'.$site->id.'/goals', ['name' => 'Thanks', 'type' => 'path', 'value' => '/thanks/'])->assertSessionHasNoErrors();
        $this->pageviews($site);
        app(Aggregator::class)->run();

        $this->assertSame('exact', DB::table('goal_versions')->value('match_mode'));
        $this->assertSame(1, $this->hits($site));
    }

    public function test_a_new_version_can_change_the_mode_and_is_backfilled_alone(): void
    {
        $site = $this->site();
        $this->pageviews($site);
        app(Aggregator::class)->run();
        $id = $this->define($site, 'exact', '/thanks/a');
        $this->drain();
        $this->assertSame(1, (int) DB::table('stats_goal_daily')->where('goal_id', $id)->where('version', 1)->sum('hits'));

        $this->put('/sites/'.$site->id.'/goals/'.$id, ['name' => 'Thanks', 'type' => 'path', 'match' => 'wildcard', 'value' => '/thanks/*'])->assertSessionHasNoErrors();
        $this->drain();

        $this->assertSame('wildcard', DB::table('goal_versions')->where('goal_id', $id)->where('version', 2)->value('match_mode'));
        $this->assertSame(1, (int) DB::table('stats_goal_daily')->where('goal_id', $id)->where('version', 1)->sum('hits'));
        $this->assertSame(2, (int) DB::table('stats_goal_daily')->where('goal_id', $id)->where('version', 2)->sum('hits'));
    }

    public function test_invalid_patterns_are_refused(): void
    {
        $site = $this->site();
        $post = fn (array $input) => $this->post('/sites/'.$site->id.'/goals', $input + ['name' => 'Thanks', 'type' => 'path', 'value' => '/thanks/*']);

        $post(['type' => 'event', 'value' => 'signup', 'match' => 'prefix'])->assertSessionHasErrors('match');
        $post(['match' => 'regex'])->assertSessionHasErrors('match');
        $post(['match' => 'wildcard', 'value' => '/thanks*'])->assertSessionHasErrors('value');
        $post(['match' => 'wildcard', 'value' => '/thanks'])->assertSessionHasErrors('value');
        $this->assertDatabaseCount('goals', 0);
    }

    public function test_the_preview_lists_the_five_most_viewed_matching_paths_of_the_last_thirty_days(): void
    {
        $this->travelTo('2026-11-10 12:00:00');
        $site = $this->site();
        $rows = [['/thanks/a', 9, '2026-11-09'], ['/thanks/b', 8, '2026-11-01'], ['/thanks/c', 7, '2026-10-20'], ['/thanks/d', 6, '2026-11-09'], ['/thanks/e/f', 5, '2026-11-09'], ['/thanks/g', 4, '2026-11-09'], ['/thanks/old', 99, '2026-09-01'], ['/other', 50, '2026-11-09'], ['/thanks/', 40, '2026-11-09']];
        foreach ($rows as [$path, $count, $date]) {
            DB::table('stats_dimension_daily')->insert(['website_id' => $site->id, 'stat_date' => $date, 'dimension_type' => 'path', 'dimension_hash' => hash('sha256', $path), 'dimension_value' => $path, 'metric_count' => $count]);
        }

        $response = $this->getJson('/sites/'.$site->id.'/goals/preview?match=wildcard&value=/thanks/*')->assertOk();

        $this->assertSame([['path' => '/thanks/a', 'pageviews' => 9], ['path' => '/thanks/b', 'pageviews' => 8], ['path' => '/thanks/c', 'pageviews' => 7], ['path' => '/thanks/d', 'pageviews' => 6], ['path' => '/thanks/e/f', 'pageviews' => 5]], $response->json('data'));
        $this->getJson('/sites/'.$site->id.'/goals/preview?match=wildcard&value=/thanks*')->assertUnprocessable();

        $viewer = User::factory()->create();
        $site->members()->attach($viewer, ['role' => 'viewer']);
        $this->actingAs($viewer)->getJson('/sites/'.$site->id.'/goals/preview?match=prefix&value=/thanks')->assertOk();
        $this->actingAs(User::factory()->create())->getJson('/sites/'.$site->id.'/goals/preview?match=prefix&value=/thanks')->assertForbidden();
    }
}
