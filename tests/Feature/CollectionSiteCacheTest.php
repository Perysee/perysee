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

use App\Analytics\Ingestion\SiteCache;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use App\Support\Coordination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\QueryBudget;
use Tests\TestCase;

/** The collector keeps the site row between hits; a change of the site must still apply to the very next one. */
class CollectionSiteCacheTest extends TestCase
{
    use QueryBudget, RefreshDatabase;

    private const AGENT = 'Mozilla/5.0 Firefox/140.0';

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->site = Website::factory()->create(['first_collected_at' => now('UTC')]);
    }

    private function collect(array $extra = []): TestResponse
    {
        $payload = $extra + ['v' => 1, 'site' => $this->site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => $this->site->domain, 'path' => '/', 'consent' => true];

        return $this->withHeaders(['Origin' => 'https://'.$this->site->domain, 'User-Agent' => self::AGENT])->postJson('/api/collect', $payload);
    }

    public function test_a_later_hit_costs_its_insert_only(): void
    {
        $this->collect()->assertNoContent();

        $statements = $this->assertQueryBudget(1, fn () => $this->collect()->assertNoContent());

        $this->assertStringStartsWith('insert into', $statements[0]);
    }

    public function test_a_known_visitor_costs_one_statement_more(): void
    {
        $this->site->update(['track_visitors' => true]);
        $this->collect()->assertNoContent();

        $this->assertQueryBudget(2, fn () => $this->collect()->assertNoContent());
    }

    public function test_a_change_of_settings_applies_to_the_next_hit(): void
    {
        $this->collect(['consent' => false])->assertForbidden();
        $this->site->update(['consent_required' => false]);
        $this->collect(['consent' => false])->assertNoContent();

        $this->site->update(['excluded_paths' => ['/']]);
        $this->collect()->assertForbidden();
    }

    public function test_deleting_the_site_stops_collection_at_once(): void
    {
        $owner = User::factory()->create(['is_admin' => true]);
        $this->site->members()->attach($owner, ['role' => 'owner']);
        $this->collect()->assertNoContent();

        $this->actingAs($owner)->delete('/sites/'.$this->site->id, ['confirmation' => $this->site->domain])->assertRedirect();

        $this->collect()->assertNotFound();
        $this->assertDatabaseCount('events', 1);
    }

    public function test_a_site_deleted_while_a_hit_is_in_flight_keeps_no_event(): void
    {
        $this->collect()->assertNoContent();
        $site = $this->site;
        // The quota is asked after the site was read and before the insert.
        $this->app->instance(Coordination::class, new class($site) implements Coordination
        {
            public function __construct(private Website $site) {}

            public function throttle(string $key, int $maxAttempts, int $decaySeconds): bool
            {
                // What the deletion of another request leaves once committed: the row, and a new generation.
                DB::table('websites')->where('id', $this->site->id)->update(['deleting_at' => now('UTC')]);
                Cache::forever('perysee.sites.generation', 'after the deletion');

                return true;
            }

            public function failure(string $name): void {}

            public function failures(string $name): int
            {
                return 0;
            }
        });

        $this->collect()->assertNotFound();

        $this->assertDatabaseCount('events', 1);
    }

    public function test_the_first_event_of_a_site_is_dated_once(): void
    {
        $this->site->forceFill(['first_collected_at' => null])->save();
        $this->collect(['age' => 600])->assertNoContent();
        $first = $this->site->fresh()->first_collected_at;

        $this->assertQueryBudget(2, fn () => $this->collect()->assertNoContent());
        $this->assertEquals($first, $this->site->fresh()->first_collected_at);
    }

    public function test_a_database_cache_is_not_used_to_spare_the_database(): void
    {
        config(['cache.default' => 'database']);

        $this->assertFalse(SiteCache::enabled());
    }

    public function test_the_salt_kept_in_the_cache_ends_with_its_day(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 10, 24)->setTime(12, 0));
        $this->site->update(['track_visitors' => true]);
        $this->collect()->assertNoContent();
        $this->assertSame(DB::table('visitor_salts')->value('salt'), Cache::get('perysee.visitor-salt.2026-10-24'));

        $this->travelTo(now('UTC')->setDate(2026, 10, 26)->setTime(0, 1));

        $this->assertNull(Cache::get('perysee.visitor-salt.2026-10-24'));
    }
}
