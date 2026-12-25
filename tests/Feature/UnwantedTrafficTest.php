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
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UnwantedTrafficTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->site = Website::factory()->create(['domain' => 'shop.example', 'allowed_domains' => ['shop.example'], 'consent_required' => false, 'blocked_referrers' => ['spam.example']]);
    }

    private function arrive(?string $ref, array $more = [])
    {
        $payload = ['v' => 1, 'site' => $this->site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => 'shop.example', 'path' => '/', 'consent' => false, 'ref' => $ref] + $more;

        return $this->withHeader('Origin', 'https://shop.example')->postJson('/api/collect', $payload);
    }

    public function test_a_blocked_referrer_and_its_subdomains_are_refused_and_said_why(): void
    {
        $this->arrive('https://spam.example')->assertForbidden();
        $this->arrive('https://win.spam.example')->assertForbidden();
        $this->assertSame(0, DB::table('events')->count());
        $this->assertSame('referrer_blocked', DB::table('collection_diagnostics')->value('cause'));

        $this->arrive('https://notspam.example')->assertNoContent();
        $this->arrive(null)->assertNoContent();
        $this->assertSame(2, DB::table('events')->count());
    }

    public function test_the_list_is_typed_one_per_line_and_kept_as_hosts(): void
    {
        $owner = User::factory()->create();
        $this->site->members()->attach($owner, ['role' => 'owner']);

        $this->actingAs($owner)->put('/sites/'.$this->site->id, ['name' => $this->site->name, 'domain' => 'shop.example', 'allowed_domains' => 'shop.example', 'timezone' => 'UTC', 'tracking_mode' => 'pageviews', 'consent_required' => false, 'blocked_referrers' => "https://Bad.example/page\n\n worse.example "])->assertSessionHasNoErrors();

        $this->assertSame(['bad.example', 'worse.example'], $this->site->fresh()->blocked_referrers);
    }
}
