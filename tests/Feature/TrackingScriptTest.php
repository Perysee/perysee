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

use App\Analytics\Ingestion\TrackerAsset;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * /lueur.js is served by Apache from public/tracker when the .htaccess rules can apply, and by this route otherwise
 * (ADR 015). Both use the same cache rule: one hour for the address of the snippet, a year for a fingerprinted one.
 */
class TrackingScriptTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    public function test_the_fallback_route_keeps_the_snippet_address_fresh(): void
    {
        $response = $this->get('/lueur.js')->assertOk();

        $this->assertSame('max-age=3600, public', $response->headers->get('Cache-Control'));
        $response->assertHeader('Access-Control-Allow-Origin', '*')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Vary', 'Accept-Encoding');
    }

    public function test_the_fallback_route_caches_a_fingerprinted_address_for_a_year(): void
    {
        $response = $this->withHeader('Accept-Encoding', 'gzip')->get('/lueur.js?v='.app(TrackerAsset::class)->fingerprint())->assertOk()->assertHeader('Content-Encoding', 'gzip');

        $this->assertSame('immutable, max-age=31536000, public', $response->headers->get('Cache-Control'));
    }

    public function test_the_fingerprint_is_the_one_written_by_the_build(): void
    {
        $built = json_decode((string) file_get_contents(public_path('tracker/lueur.v1.json')), true);

        $this->assertSame(substr(hash_file('sha256', public_path('tracker/lueur.v1.js')), 0, 12), $built['hash']);
        $this->assertSame($built['hash'], app(TrackerAsset::class)->fingerprint());
    }

    public function test_the_fingerprint_is_computed_when_the_build_did_not_write_it(): void
    {
        $directory = sys_get_temp_dir().'/perysee-tracker-'.bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory.'/lueur.v1.js', 'lueur');
        try {
            $this->assertSame(substr(hash('sha256', 'lueur'), 0, 12), (new TrackerAsset($directory))->fingerprint());
            unlink($directory.'/lueur.v1.js');
            $this->assertNull((new TrackerAsset($directory))->fingerprint());
            $this->assertSame(route('tracker.script'), (new TrackerAsset($directory))->versionedUrl());
        } finally {
            @unlink($directory.'/lueur.v1.js');
            rmdir($directory);
        }
    }

    public function test_the_snippet_given_to_site_owners_has_no_fingerprint(): void
    {
        $owner = User::factory()->create();
        $site = Website::factory()->create();
        $site->members()->attach($owner, ['role' => 'owner']);

        $this->actingAs($owner)->get('/sites/'.$site->id.'/tracking')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('snippet', fn (string $snippet) => str_contains($snippet, 'src="'.route('tracker.script').'"') && ! str_contains($snippet, '?v=')));
    }

    public function test_the_installation_check_loads_the_fingerprinted_script(): void
    {
        $owner = User::factory()->create();
        $site = Website::factory()->create();
        $site->members()->attach($owner, ['role' => 'owner']);

        $this->actingAs($owner)->get('/sites/'.$site->id.'/tracking/verify')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('trackerFingerprint', app(TrackerAsset::class)->fingerprint()));
    }

    public function test_the_demo_page_loads_the_fingerprinted_script(): void
    {
        $owner = User::factory()->create();
        $site = Website::factory()->create(['is_demo' => true]);
        $site->members()->attach($owner, ['role' => 'owner']);
        $this->app->instance('env', 'local');

        $this->actingAs($owner)->get('/demo/'.$site->id)->assertOk()->assertSee('src="'.route('tracker.script', ['v' => app(TrackerAsset::class)->fingerprint()]).'"', false);
    }
}
