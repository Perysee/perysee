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
use App\Support\Integration\PlatformReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The plugins read the tracker attributes of a site with its public key, and report their platform. */
class IntegrationEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        Cache::flush();
    }

    public function test_it_gives_the_public_attributes_of_the_snippet_and_the_currency(): void
    {
        $site = Website::factory()->create(['tracking_mode' => 'sessions', 'currency' => 'EUR', 'track_404' => true, 'consent_required' => false]);

        $response = $this->getJson('/api/sites/'.$site->public_id.'/integration')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $this->assertSame(['site', 'script', 'attributes', 'currency', 'mode'], array_keys($response->json()));
        $this->assertSame(['data-site' => $site->public_id, 'data-mode' => 'sessions', 'data-consent-required' => 'false', 'data-not-found' => 'auto'], $response->json('attributes'));
        $this->assertSame('EUR', $response->json('currency'));
        $this->assertStringEndsWith('/lueur.js', $response->json('script'));
        $this->assertNull(app(PlatformReport::class)->of($site), 'nothing reported without a platform');
    }

    public function test_a_plugin_reports_its_platform_version_and_flags_only_from_the_lists(): void
    {
        $site = Website::factory()->create();

        $this->getJson('/api/sites/'.$site->public_id.'/integration?platform=wordpress&version=1.2.0&woocommerce=1&admin=1')->assertOk();
        $this->assertSame(['name' => 'wordpress', 'version' => '1.2.0', 'woocommerce' => true], array_diff_key(app(PlatformReport::class)->of($site), ['reported_at' => 0]));

        $this->getJson('/api/sites/'.$site->public_id.'/integration?platform=joomla&version=1.0.0')->assertOk();
        $this->getJson('/api/sites/'.$site->public_id.'/integration?platform=prestashop&version=<script>')->assertOk();
        $this->assertSame('wordpress', app(PlatformReport::class)->of($site)['name']);
    }

    public function test_an_unknown_or_deleted_site_is_not_found_and_reads_are_limited(): void
    {
        $site = Website::factory()->create(['deleting_at' => now()]);
        $this->getJson('/api/sites/'.$site->public_id.'/integration')->assertNotFound();
        $this->getJson('/api/sites/not-a-key/integration')->assertNotFound();

        $live = Website::factory()->create();
        for ($i = 0; $i < 28; $i++) {
            $this->getJson('/api/sites/'.$live->public_id.'/integration');
        }
        $this->getJson('/api/sites/'.$live->public_id.'/integration')->assertStatus(429);
    }

    public function test_reporting_never_touches_the_collected_events(): void
    {
        $site = Website::factory()->create();
        DB::enableQueryLog();

        $this->getJson('/api/sites/'.$site->public_id.'/integration?platform=prestashop&version=1.0.0&sales=1')->assertOk();

        $this->assertSame([], array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], '"events"') || str_contains($q['query'], 'websites" set')));
    }
}
