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

use App\Support\Apcu\ApcuCoordination;
use App\Support\Apcu\ApcuProbe;
use App\Support\Apcu\ApcuStore;
use App\Support\CacheCoordination;
use App\Support\Coordination;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakeApcuStore;
use Tests\TestCase;

/**
 * APCu counts the collection limit only once two requests served by two different processes proved that they see
 * the same memory. Anything else (no APCu, a memory per process, a single process so far, the command line) keeps
 * the limiter on the cache, without an error.
 */
class ApcuProbeTest extends TestCase
{
    private function probe(FakeApcuStore $apcu, string $sapi = 'fpm-fcgi'): ApcuProbe
    {
        return new ApcuProbe($apcu, $sapi);
    }

    public function test_two_processes_that_share_apcu_prove_it(): void
    {
        $memory = FakeApcuStore::shared();

        $this->assertFalse($this->probe(new FakeApcuStore(101, $memory))->shared(), 'the first request only starts the proof');
        $this->assertSame('pending', $this->probe(new FakeApcuStore(101, $memory))->status(), 'the same process proves nothing');
        $this->assertTrue($this->probe(new FakeApcuStore(202, $memory))->shared());
        $this->assertSame('shared', Cache::get(ApcuProbe::VERDICT));
        $this->assertTrue($this->probe(new FakeApcuStore(303, $memory))->shared(), 'the verdict is kept');
    }

    public function test_a_memory_per_process_is_not_shared(): void
    {
        $this->assertFalse($this->probe(new FakeApcuStore(101))->shared());
        $this->assertFalse($this->probe(new FakeApcuStore(202))->shared());

        $this->assertSame('private', Cache::get(ApcuProbe::VERDICT));
        $this->assertSame('private', $this->probe(new FakeApcuStore(303))->status());
    }

    public function test_the_verdict_is_proved_again_after_a_day(): void
    {
        $this->probe(new FakeApcuStore(101))->status();
        $this->probe(new FakeApcuStore(202))->status();
        $this->travel(ApcuProbe::VERDICT_SECONDS + 1)->seconds();

        $this->assertSame('pending', $this->probe(new FakeApcuStore(303))->status());
    }

    public function test_without_apcu_or_on_the_command_line_nothing_is_proved(): void
    {
        $this->assertSame('unavailable', $this->probe(new FakeApcuStore(101, available: false))->status());
        $this->assertSame('cli', $this->probe(new FakeApcuStore(101, FakeApcuStore::shared()), 'cli')->status());
        $this->assertNull(Cache::get(ApcuProbe::PROBE));
    }

    public function test_the_limiter_uses_apcu_only_once_it_is_proved_shared(): void
    {
        $memory = FakeApcuStore::shared();
        $bind = function (FakeApcuStore $apcu): Coordination {
            $this->app->instance(ApcuStore::class, $apcu);
            $this->app->instance(ApcuProbe::class, new ApcuProbe($apcu, 'fpm-fcgi'));
            $this->app->forgetInstance(Coordination::class);

            return app(Coordination::class);
        };

        $this->assertInstanceOf(CacheCoordination::class, $bind(new FakeApcuStore(101, $memory)));
        $this->assertInstanceOf(ApcuCoordination::class, $bind(new FakeApcuStore(202, $memory)));
        Cache::forget(ApcuProbe::VERDICT);
        $this->assertInstanceOf(CacheCoordination::class, $bind(new FakeApcuStore(101, available: false)));
    }

    public function test_a_module_binding_still_takes_precedence(): void
    {
        Cache::put(ApcuProbe::VERDICT, 'shared', ApcuProbe::VERDICT_SECONDS);
        $this->app->instance(ApcuProbe::class, new ApcuProbe(new FakeApcuStore(202, FakeApcuStore::shared()), 'fpm-fcgi'));
        // What the Redis module does when it is active: it binds its own coordination after the Core.
        $redis = new CacheCoordination;
        $this->app->singleton(Coordination::class, fn (): Coordination => $redis);

        $this->assertSame($redis, app(Coordination::class));
    }

    public function test_the_apcu_limiter_counts_a_group_as_a_whole(): void
    {
        $limiter = new ApcuCoordination(new FakeApcuStore(101, FakeApcuStore::shared()));

        $this->assertTrue($limiter->throttleMany('k', 10, 60, 6));
        $this->assertFalse($limiter->throttleMany('k', 10, 60, 5), 'six plus five would pass ten');
        $this->assertTrue($limiter->throttleMany('k', 10, 60, 4), 'the refused group was not counted');
        $this->assertFalse($limiter->throttle('k', 10, 60));
        $this->assertFalse($limiter->throttleMany('other', 10, 60, 11), 'a group larger than the limit is always refused');
        $this->travel(61)->seconds();
        $this->assertTrue($limiter->throttleMany('k', 10, 60, 10));
    }
}
