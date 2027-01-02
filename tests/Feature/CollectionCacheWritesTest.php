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
use App\Models\Website;
use App\Support\Apcu\ApcuCoordination;
use App\Support\Apcu\ApcuProbe;
use App\Support\Apcu\ApcuStore;
use App\Support\CacheCoordination;
use App\Support\Coordination;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeApcuStore;
use Tests\TestCase;

/**
 * What the collector writes to the disk of a shared host, where the cache is made of files (CACHE_STORE=file). Each
 * written cache file is counted. With a proven shared APCu, a received batch writes none; without, the limiter
 * keeps its files and nothing else changes: same limit, same 429.
 */
class CollectionCacheWritesTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    private CountingFileStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->directory = sys_get_temp_dir().'/perysee-cache-writes-'.bin2hex(random_bytes(4));
        $this->store = new CountingFileStore(new Filesystem, $this->directory);
        $store = $this->store;
        Cache::extend('counting', static fn () => Cache::repository($store));
        config(['cache.stores.counting' => ['driver' => 'counting'], 'cache.default' => 'counting', 'cache.limiter' => 'counting']);
        app('cache')->forgetDriver('counting');
        app()->forgetInstance(RateLimiter::class);
        \Illuminate\Support\Facades\RateLimiter::clearResolvedInstance(RateLimiter::class);
        Cache::clearResolvedInstance('cache');
        app()->forgetInstance(Coordination::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    /** A site the collector has already read: its row is written to the cache once every five minutes, not per send. */
    private function knownSite(): Website
    {
        $site = Website::factory()->create(['first_collected_at' => now('UTC')]);
        SiteCache::find($site->public_id);

        return $site;
    }

    private function item(Website $site, array $extra = []): array
    {
        return array_merge(['v' => 1, 'site' => $site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => $site->domain, 'path' => '/', 'consent' => true], $extra);
    }

    private function send(Website $site, array $body): TestResponse
    {
        return $this->call('POST', '/api/collect', server: ['CONTENT_TYPE' => 'text/plain;charset=UTF-8', 'HTTP_ORIGIN' => 'https://'.$site->domain], content: json_encode($body));
    }

    /** A batch of ten events, with a send identifier as Lueur gives it. */
    private function batch(Website $site, string $send): array
    {
        return array_map(fn (int $i): array => $this->item($site, ['path' => '/p'.$i, 'b' => $send]), range(1, 10));
    }

    private function writesDuring(callable $work): int
    {
        $before = $this->store->writes;
        $work();

        return $this->store->writes - $before;
    }

    /** The collector on a proven, shared APCu (two PHP-FPM workers that see the same memory). */
    private function sharedApcu(): void
    {
        $memory = FakeApcuStore::shared();
        Cache::put(ApcuProbe::VERDICT, 'shared', ApcuProbe::VERDICT_SECONDS);
        $this->app->instance(ApcuProbe::class, new ApcuProbe(new FakeApcuStore(1001, $memory), 'fpm-fcgi'));
        $this->app->instance(ApcuStore::class, new FakeApcuStore(1001, $memory));
        app()->forgetInstance(Coordination::class);
        $this->store->writes = 0;
    }

    public function test_today_a_batch_writes_the_counter_and_the_mark_of_its_send(): void
    {
        $site = $this->knownSite();
        $this->assertInstanceOf(CacheCoordination::class, app(Coordination::class));

        // The first batch of a window creates the counter and its timer; every batch then rewrites the counter and marks its send.
        $first = $this->writesDuring(fn () => $this->send($site, $this->batch($site, 'aaaaaaaaaaaaaaaa'))->assertNoContent());
        $next = $this->writesDuring(fn () => $this->send($site, $this->batch($site, 'bbbbbbbbbbbbbbbb'))->assertNoContent());
        $single = $this->writesDuring(fn () => $this->send($site, $this->item($site, ['path' => '/one']))->assertNoContent());

        $this->assertSame(4, $first, 'timer, counter created, counter incremented, mark of the send');
        $this->assertSame(2, $next, 'counter, mark of the send');
        $this->assertSame(1, $single, 'an event without send identifier leaves no mark');
        $this->assertSame(21, DB::table('events')->count());
    }

    public function test_with_a_shared_apcu_a_batch_writes_nothing_to_the_disk(): void
    {
        $site = $this->knownSite();
        $this->sharedApcu();
        $this->assertInstanceOf(ApcuCoordination::class, app(Coordination::class));

        $writes = $this->writesDuring(function () use ($site): void {
            $this->send($site, $this->batch($site, 'aaaaaaaaaaaaaaaa'))->assertNoContent();
            $this->send($site, $this->batch($site, 'bbbbbbbbbbbbbbbb'))->assertNoContent();
            $this->send($site, $this->item($site, ['path' => '/one']))->assertNoContent();
        });

        $this->assertSame(0, $writes);
        $this->assertSame(21, DB::table('events')->count());
        // The marks still stop a replay.
        $this->send($site, $this->batch($site, 'aaaaaaaaaaaaaaaa'))->assertNoContent()->assertHeader('X-Perysee-Duplicate', 'batch');
        $this->assertSame(21, DB::table('events')->count());
    }

    public function test_with_a_shared_apcu_a_send_that_was_not_stored_gives_its_mark_back(): void
    {
        $site = Website::factory()->create();
        $this->sharedApcu();
        $fail = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$fail): void {
            if ($fail && str_starts_with(strtolower(str_replace(['`', '"'], '', $query)), 'insert into events')) {
                throw new \RuntimeException('disk full');
            }
        });

        $this->send($site, $this->batch($site, 'aaaaaaaaaaaaaaaa'))->assertStatus(503);
        $fail = false;
        $this->send($site, $this->batch($site, 'aaaaaaaaaaaaaaaa'))->assertNoContent()->assertHeaderMissing('X-Perysee-Duplicate');

        $this->assertSame(10, DB::table('events')->count());
    }

    public function test_with_a_shared_apcu_the_limit_and_the_429_do_not_change(): void
    {
        config(['perysee.collect.rate_limit' => ['max_attempts' => 25, 'decay_seconds' => 60]]);
        $site = Website::factory()->create();
        $this->sharedApcu();

        $this->send($site, $this->batch($site, 'aaaaaaaaaaaaaaaa'))->assertNoContent();
        $this->send($site, $this->batch($site, 'bbbbbbbbbbbbbbbb'))->assertNoContent();
        // 20 counted: a batch of 10 would pass the limit of 25, and is refused as a whole, without being counted.
        $this->send($site, $this->batch($site, 'cccccccccccccccc'))->assertStatus(429);
        $this->send($site, array_slice($this->batch($site, 'dddddddddddddddd'), 0, 5))->assertNoContent();
        $this->send($site, $this->item($site, ['path' => '/over']))->assertStatus(429);
        $this->assertSame(25, DB::table('events')->count());

        // The window ends a minute after its first event.
        $this->travel(61)->seconds();
        $this->send($site, $this->item($site, ['path' => '/later']))->assertNoContent();
    }

    public function test_without_a_shared_apcu_the_limit_and_the_429_are_the_same(): void
    {
        config(['perysee.collect.rate_limit' => ['max_attempts' => 25, 'decay_seconds' => 60]]);
        $site = Website::factory()->create();

        $this->send($site, $this->batch($site, 'aaaaaaaaaaaaaaaa'))->assertNoContent();
        $this->send($site, $this->batch($site, 'bbbbbbbbbbbbbbbb'))->assertNoContent();
        $this->send($site, $this->batch($site, 'cccccccccccccccc'))->assertStatus(429);
        $this->send($site, array_slice($this->batch($site, 'dddddddddddddddd'), 0, 5))->assertNoContent();
        $this->send($site, $this->item($site, ['path' => '/over']))->assertStatus(429);
        $this->assertSame(25, DB::table('events')->count());
        $this->travel(61)->seconds();
        $this->send($site, $this->item($site, ['path' => '/later']))->assertNoContent();
    }
}

/** A file cache that counts the files it writes. */
final class CountingFileStore extends FileStore
{
    public int $writes = 0;

    public function put($key, $value, $seconds)
    {
        $this->writes++;

        return parent::put($key, $value, $seconds);
    }

    public function add($key, $value, $seconds)
    {
        $added = parent::add($key, $value, $seconds);
        $this->writes += $added ? 1 : 0;

        return $added;
    }
}
