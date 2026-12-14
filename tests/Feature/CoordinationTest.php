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

use App\Analytics\InstanceHealth;
use App\Installation\InstallationState;
use App\Models\Website;
use App\Support\BatchThrottle;
use App\Support\CacheCoordination;
use App\Support\Coordination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CoordinationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function recorder(bool $allow = true): Coordination
    {
        return new class($allow) implements Coordination
        {
            /** @var list<array{string, string, int, int}|array{string, string}> */
            public array $calls = [];

            public function __construct(private bool $allow) {}

            public function throttle(string $key, int $maxAttempts, int $decaySeconds): bool
            {
                $this->calls[] = ['throttle', $key, $maxAttempts, $decaySeconds];

                return $this->allow;
            }

            public function failure(string $name): void
            {
                $this->calls[] = ['failure', $name];
            }

            public function failures(string $name): int
            {
                return 7;
            }
        };
    }

    private function collect(Website $site, array $extra = [])
    {
        return $this->withHeader('Origin', 'https://'.$site->domain)->postJson('/api/collect', array_merge(['v' => 1, 'site' => $site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => $site->domain, 'path' => '/', 'consent' => true], $extra));
    }

    public function test_the_default_implementation_is_the_cache_backed_one(): void
    {
        $this->assertInstanceOf(CacheCoordination::class, app(Coordination::class));
    }

    public function test_the_default_throttle_allows_up_to_the_limit_then_refuses_without_counting_more(): void
    {
        $coordination = new CacheCoordination;

        $this->assertTrue($coordination->throttle('t:a', 2, 60));
        $this->assertTrue($coordination->throttle('t:a', 2, 60));
        $this->assertFalse($coordination->throttle('t:a', 2, 60));
        $this->assertTrue($coordination->throttle('t:b', 2, 60));
    }

    public function test_the_default_implementation_counts_several_hits_at_once_and_refuses_a_group_that_would_pass_the_limit(): void
    {
        $coordination = new CacheCoordination;
        $this->assertInstanceOf(BatchThrottle::class, $coordination);

        $this->assertTrue($coordination->throttleMany('t:c', 5, 60, 3));
        $this->assertFalse($coordination->throttleMany('t:c', 5, 60, 3), 'Three more would make six out of five.');
        $this->assertTrue($coordination->throttleMany('t:c', 5, 60, 2));
        $this->assertFalse($coordination->throttle('t:c', 5, 60));
        $this->assertFalse($coordination->throttleMany('t:d', 5, 60, 6), 'A group larger than the limit is never allowed.');
        $this->assertTrue($coordination->throttleMany('t:d', 5, 60, 5));
    }

    /**
     * Modules bind their own Coordination (the Redis module implements the three-parameter throttle): changing that
     * signature is a fatal error as soon as the service is resolved. Batches use the separate BatchThrottle.
     */
    public function test_the_throttle_of_the_module_interface_keeps_its_three_parameters(): void
    {
        $parameters = (new \ReflectionMethod(Coordination::class, 'throttle'))->getParameters();

        $this->assertSame(['key', 'maxAttempts', 'decaySeconds'], array_map(fn (\ReflectionParameter $parameter): string => $parameter->getName(), $parameters));
        $this->assertSame(['string', 'int', 'int'], array_map(fn (\ReflectionParameter $parameter): string => (string) $parameter->getType(), $parameters));
        $this->assertSame('bool', (string) (new \ReflectionMethod(Coordination::class, 'throttle'))->getReturnType());
    }

    public function test_a_coordination_without_batch_throttle_counts_a_batch_one_hit_at_a_time(): void
    {
        config(['perysee.collect.rate_limit' => ['max_attempts' => 5, 'decay_seconds' => 60]]);
        $site = Website::factory()->create();
        // The interface as a module implements it: three parameters, no BatchThrottle.
        $this->app->instance(Coordination::class, new class implements Coordination
        {
            /** @var array<string, int> */
            public array $counts = [];

            public function throttle(string $key, int $maxAttempts, int $decaySeconds): bool
            {
                if (($this->counts[$key] ?? 0) >= $maxAttempts) {
                    return false;
                }
                $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;

                return true;
            }

            public function failure(string $name): void {}

            public function failures(string $name): int
            {
                return 0;
            }
        });
        $item = ['v' => 1, 'site' => $site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => $site->domain, 'path' => '/', 'consent' => true];
        $send = fn (int $count) => $this->call('POST', '/api/collect', server: ['CONTENT_TYPE' => 'text/plain', 'HTTP_ORIGIN' => 'https://'.$site->domain], content: json_encode(array_fill(0, $count, $item)));

        $send(3)->assertNoContent();
        $this->assertDatabaseCount('events', 3);
        $send(3)->assertStatus(429);
        $this->assertDatabaseCount('events', 3);
        $send(1)->assertStatus(429);
        $this->assertDatabaseCount('events', 3);
    }

    public function test_the_default_failure_counters_use_the_cache(): void
    {
        $coordination = new CacheCoordination;

        $coordination->failure('collection_failures');
        $coordination->failure('collection_failures');

        $this->assertSame(2, $coordination->failures('collection_failures'));
        $this->assertSame(2, (int) Cache::get('analytics:collection_failures'));
    }

    public function test_collection_is_throttled_through_the_bound_service(): void
    {
        $site = Website::factory()->create();
        $recorder = $this->recorder(allow: false);
        $this->app->instance(Coordination::class, $recorder);

        $this->collect($site)->assertStatus(429);

        $this->assertSame('throttle', $recorder->calls[0][0]);
        $this->assertSame([120, 60], [$recorder->calls[0][2], $recorder->calls[0][3]]);
        $this->assertSame(['failure', 'collection_rejections'], $recorder->calls[1]);
        $this->assertDatabaseCount('events', 0);
    }

    public function test_the_collection_limit_is_a_setting_that_defaults_to_120_a_minute(): void
    {
        $this->assertSame(['max_attempts' => 120, 'decay_seconds' => 60], config('perysee.collect.rate_limit'));
        config(['perysee.collect.rate_limit' => ['max_attempts' => 5, 'decay_seconds' => 30]]);
        $site = Website::factory()->create();
        $recorder = $this->recorder();
        $this->app->instance(Coordination::class, $recorder);

        $this->collect($site)->assertNoContent();

        $this->assertSame([5, 30], [$recorder->calls[0][2], $recorder->calls[0][3]]);
    }

    public function test_collection_failures_are_counted_through_the_bound_service(): void
    {
        $site = Website::factory()->create();
        $recorder = $this->recorder();
        $this->app->instance(Coordination::class, $recorder);

        $this->withHeader('Origin', 'https://elsewhere.example')->postJson('/api/collect', ['v' => 1, 'site' => $site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => $site->domain, 'path' => '/', 'consent' => true])->assertForbidden();

        $this->assertContains(['failure', 'collection_rejections'], $recorder->calls);
    }

    public function test_the_health_snapshot_reads_its_counters_from_the_bound_service(): void
    {
        $this->app->instance(Coordination::class, $this->recorder());

        $snapshot = app(InstanceHealth::class)->snapshot();

        $this->assertSame(7, $snapshot['collection_failures']);
        $this->assertSame(7, $snapshot['collection_rejections']);
    }
}
