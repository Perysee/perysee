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

use App\Installation\InstallationState;
use App\Models\Website;
use App\Support\Coordination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Every answer of the collector, refusals included, can be read by the tracker from the visited site: it carries
 * Access-Control-Allow-Origin and exposes Retry-After, so that Lueur can back off on 429 and 503 (ADR 015).
 */
class TrackingBackoffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function payload(Website $site, array $extra = []): array
    {
        return array_merge(['v' => 1, 'site' => $site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => $site->domain, 'path' => '/', 'consent' => true], $extra);
    }

    private function assertReadable(TestResponse $response): TestResponse
    {
        $response->assertHeader('Access-Control-Allow-Origin', '*');
        $exposed = array_map('trim', explode(',', (string) $response->headers->get('Access-Control-Expose-Headers')));
        $this->assertContains('Retry-After', $exposed);

        return $response;
    }

    public function test_an_accepted_event_exposes_retry_after(): void
    {
        $site = Website::factory()->create();

        $this->assertReadable($this->withHeader('Origin', 'https://'.$site->domain)->postJson('/api/collect', $this->payload($site))->assertNoContent());
    }

    public function test_a_quota_refusal_tells_when_to_come_back(): void
    {
        config(['perysee.collect.rate_limit' => ['max_attempts' => 1, 'decay_seconds' => 45]]);
        $site = Website::factory()->create();
        $this->withHeader('Origin', 'https://'.$site->domain)->postJson('/api/collect', $this->payload($site))->assertNoContent();

        $response = $this->assertReadable($this->withHeader('Origin', 'https://'.$site->domain)->postJson('/api/collect', $this->payload($site))->assertStatus(429));

        $response->assertHeader('Retry-After', '45');
    }

    public function test_validation_and_policy_refusals_are_readable_without_retry_after(): void
    {
        $site = Website::factory()->create();

        $invalid = $this->assertReadable($this->withHeader('Origin', 'https://'.$site->domain)->postJson('/api/collect', $this->payload($site, ['type' => 'bogus']))->assertUnprocessable());
        $forbidden = $this->assertReadable($this->withHeader('Origin', 'https://elsewhere.example')->postJson('/api/collect', $this->payload($site))->assertForbidden());
        $tooLarge = $this->assertReadable($this->withHeader('Origin', 'https://'.$site->domain)->postJson('/api/collect', $this->payload($site, ['path' => '/'.str_repeat('a', 5000)]))->assertStatus(413));

        foreach ([$invalid, $forbidden, $tooLarge] as $response) {
            $response->assertHeaderMissing('Retry-After');
        }
    }

    public function test_a_database_failure_asks_to_come_back_in_a_minute(): void
    {
        $site = Website::factory()->create();
        DB::shouldReceive('table')->with('events')->andThrow(new \RuntimeException('private SQL failure'));

        $this->assertReadable($this->withHeader('Origin', 'https://'.$site->domain)->postJson('/api/collect', $this->payload($site)))->assertStatus(503)->assertHeader('Retry-After', '60');
    }

    public function test_an_unfinished_installation_asks_to_come_back_in_a_minute(): void
    {
        $this->app->instance(InstallationState::class, new class extends InstallationState
        {
            public function isLocked(): bool
            {
                return false;
            }
        });

        $this->assertReadable($this->postJson('/api/collect', ['v' => 1]))->assertStatus(503)->assertHeader('Retry-After', '60');
    }

    public function test_the_quota_of_a_single_event_counts_one(): void
    {
        $site = Website::factory()->create();
        $calls = [];
        $this->app->instance(Coordination::class, new class($calls) implements Coordination
        {
            public function __construct(private array &$calls) {}

            public function throttle(string $key, int $maxAttempts, int $decaySeconds): bool
            {
                $this->calls[] = 1;

                return true;
            }

            public function failure(string $name): void {}

            public function failures(string $name): int
            {
                return 0;
            }
        });

        $this->withHeader('Origin', 'https://'.$site->domain)->postJson('/api/collect', $this->payload($site))->assertNoContent();

        $this->assertSame([1], $calls);
    }
}
