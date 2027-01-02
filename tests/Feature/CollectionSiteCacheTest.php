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
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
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

    /** @return array<string, array{bool, bool}> batch, row removed */
    public static function lateDeletions(): array
    {
        return ['one event' => [false, false], 'a batch' => [true, false], 'one event, row gone' => [false, true], 'a batch, row gone' => [true, true]];
    }

    /**
     * The worst case: the site was read from the cache, then deleted, and no new generation says so. An event without
     * a site would stop the aggregation of every site.
     */
    #[DataProvider('lateDeletions')]
    public function test_a_site_deleted_behind_the_cache_keeps_no_event(bool $batch, bool $removed): void
    {
        $this->collect()->assertNoContent();
        // The quota is asked after the site was read and before the insert.
        $this->app->instance(Coordination::class, new class($this->site->id, $removed) implements Coordination
        {
            public function __construct(private int $site, private bool $removed) {}

            public function throttle(string $key, int $maxAttempts, int $decaySeconds): bool
            {
                $row = DB::table('websites')->where('id', $this->site);
                $this->removed ? $row->delete() : $row->update(['deleting_at' => now('UTC')]);

                return true;
            }

            public function failure(string $name): void {}

            public function failures(string $name): int
            {
                return 0;
            }
        });
        $payload = ['v' => 1, 'site' => $this->site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => $this->site->domain, 'path' => '/', 'consent' => true];

        $this->withHeaders(['Origin' => 'https://'.$this->site->domain, 'User-Agent' => self::AGENT])
            ->postJson('/api/collect', $batch ? [$payload, $payload] : $payload)->assertNotFound();

        $this->assertDatabaseCount('events', 1);
    }

    public function test_a_change_made_by_another_php_process_is_seen_on_the_next_read(): void
    {
        $directory = sys_get_temp_dir().'/perysee-site-cache-'.bin2hex(random_bytes(4));
        config(['cache.default' => 'file', 'cache.stores.file.path' => $directory, 'cache.stores.file.lock_path' => $directory]);
        app('cache')->forgetDriver('file');
        try {
            SiteCache::find($this->site->public_id);
            DB::table('websites')->where('id', $this->site->id)->update(['consent_required' => false]);
            $this->assertTrue(SiteCache::find($this->site->public_id)->consent_required, 'Served from the cache.');

            $child = new Process([PHP_BINARY, base_path('tests/Support/flush-sites-child.php'), $directory]);
            $child->mustRun();

            $this->assertFalse(SiteCache::find($this->site->public_id)->consent_required);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_an_entry_is_not_trusted_when_the_generation_was_lost(): void
    {
        SiteCache::find($this->site->public_id);
        DB::table('websites')->where('id', $this->site->id)->update(['consent_required' => false]);
        Cache::forget('perysee.sites.generation');

        $this->assertFalse(SiteCache::find($this->site->public_id)->consent_required);
    }

    public function test_the_first_event_of_a_site_is_dated_once(): void
    {
        $this->site->forceFill(['first_collected_at' => null])->save();
        $this->collect(['age' => 600])->assertNoContent();
        $first = $this->site->fresh()->first_collected_at;

        $this->assertQueryBudget(2, fn () => $this->collect()->assertNoContent());
        $this->assertEquals($first, $this->site->fresh()->first_collected_at);
    }

    /** A database cache costs the queries it should spare; the others are not seen by every PHP process. */
    public function test_the_site_is_cached_only_in_a_store_every_process_sees(): void
    {
        foreach (['file' => true, 'redis' => true, 'memcached' => true, 'database' => false, 'octane' => false, 'failover' => false, 'apc' => false] as $driver => $expected) {
            config(['cache.default' => 'probe', 'cache.stores.probe' => ['driver' => $driver]]);
            $this->assertSame($expected, SiteCache::enabled(), $driver);
        }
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

    public function test_an_empty_salt_in_the_cache_is_not_used(): void
    {
        $this->site->update(['track_visitors' => true]);
        Cache::put('perysee.visitor-salt.'.now($this->site->timezone)->toDateString(), '', 3600);

        $this->collect()->assertNoContent();

        $this->assertSame(64, strlen((string) Cache::get('perysee.visitor-salt.'.now($this->site->timezone)->toDateString())));
    }

    public function test_a_hit_fails_rather_than_hash_with_an_empty_salt(): void
    {
        $this->site->update(['track_visitors' => true]);
        $date = now($this->site->timezone)->toDateString();
        DB::table('visitor_salts')->insert(['stat_date' => $date, 'salt' => '']);

        $this->collect()->assertStatus(503);

        $this->assertNull(Cache::get('perysee.visitor-salt.'.$date));
        $this->assertDatabaseCount('visitor_seen', 0);
        $this->assertDatabaseCount('events', 0);
    }
}
