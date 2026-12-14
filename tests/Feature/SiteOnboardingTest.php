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
use App\Support\Integration\PlatformReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The guide after the creation of a site: the same validation as before, then the instructions and a live status
 * that recognises the first event and the platform a plugin reported. Owners only; the status is limited per person.
 */
class SiteOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function site(User $owner): Website
    {
        $site = Website::factory()->create(['domain' => 'acme.test', 'allowed_domains' => ['acme.test']]);
        $site->members()->attach($owner, ['role' => 'owner']);

        return $site;
    }

    public function test_creating_a_site_opens_the_guide_with_its_snippet_and_identifiers(): void
    {
        $owner = User::factory()->create();

        $response = $this->actingAs($owner)->post('/sites', ['name' => 'Acme', 'domain' => 'acme.test', 'allowed_domains' => '', 'timezone' => 'Europe/Paris'])->assertSessionHasNoErrors();
        $site = Website::query()->sole();
        $response->assertRedirect(route('sites.onboarding', $site));

        $this->get(route('sites.onboarding', $site))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'sites.onboarding')
            ->where('website.public_id', $site->public_id)
            ->where('collectorRoot', rtrim(url('/'), '/'))
            ->where('guides', ['wordpress' => '/integrations/wordpress', 'prestashop' => '/integrations/prestashop'])
            ->where('received', false)
            ->where('platform', null)
            ->where('snippet', fn (string $snippet): bool => str_contains($snippet, 'data-site="'.$site->public_id.'"'))
            ->where('siteLinks.onboarding', route('sites.onboarding', $site, false)));
    }

    public function test_creation_keeps_its_validation(): void
    {
        $this->actingAs(User::factory()->create())->from('/sites/create')->post('/sites', ['name' => '', 'domain' => 'https://acme.test/path'])
            ->assertRedirect('/sites/create')->assertSessionHasErrors(['name', 'domain', 'timezone']);
        $this->assertDatabaseCount('websites', 0);
    }

    public function test_the_status_waits_then_recognises_the_first_event_and_the_platform(): void
    {
        $owner = User::factory()->create();
        $site = $this->site($owner);
        $this->actingAs($owner);

        $this->getJson(route('sites.onboarding.status', $site))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJson(['state' => 'waiting', 'first_collected_at' => null, 'last_event' => null, 'platform' => null]);

        $this->call('POST', '/api/collect', server: ['CONTENT_TYPE' => 'text/plain;charset=UTF-8', 'HTTP_ORIGIN' => 'https://acme.test'], content: json_encode(['v' => 1, 'site' => $site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => 'acme.test', 'path' => '/hello', 'consent' => true]))->assertNoContent();
        app(PlatformReport::class)->record($site, 'wordpress', '1.4.0', ['woocommerce' => true]);

        $this->getJson(route('sites.onboarding.status', $site))->assertOk()
            ->assertJsonPath('state', 'receiving')
            ->assertJsonPath('last_event.path', '/hello')
            ->assertJsonPath('last_event.type', 'pageview')
            ->assertJsonPath('platform.name', 'wordpress')
            ->assertJsonPath('platform.woocommerce', true);
        $this->assertNotNull($site->refresh()->first_collected_at);
        $this->get(route('sites.onboarding', $site))->assertInertia(fn (Assert $page) => $page->where('received', true)->where('platform.name', 'wordpress'));
    }

    public function test_the_status_names_the_reasons_events_were_refused(): void
    {
        $owner = User::factory()->create();
        $site = $this->site($owner);

        $this->call('POST', '/api/collect', server: ['CONTENT_TYPE' => 'text/plain;charset=UTF-8', 'HTTP_ORIGIN' => 'https://elsewhere.test'], content: json_encode(['v' => 1, 'site' => $site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => 'elsewhere.test', 'path' => '/', 'consent' => true]));

        $this->actingAs($owner)->getJson(route('sites.onboarding.status', $site))->assertOk()
            ->assertJsonPath('state', 'waiting')
            ->assertJsonPath('rejections.0.cause', 'domain_not_allowed');
        $this->assertSame(0, DB::table('events')->count());
    }

    public function test_a_viewer_or_a_client_cannot_open_the_guide_nor_its_status(): void
    {
        $site = $this->site(User::factory()->create());
        foreach (['viewer', 'client', 'analyst'] as $role) {
            $member = User::factory()->create();
            $site->members()->attach($member, ['role' => $role]);
            $site->forgetRoles();

            $this->actingAs($member)->get(route('sites.onboarding', $site))->assertForbidden();
            $this->actingAs($member)->getJson(route('sites.onboarding.status', $site))->assertForbidden();
        }
        $this->actingAs(User::factory()->create())->getJson(route('sites.onboarding.status', $site))->assertForbidden();
    }

    public function test_the_status_is_limited_to_24_requests_a_minute(): void
    {
        $owner = User::factory()->create();
        $site = $this->site($owner);
        $this->actingAs($owner);

        for ($i = 0; $i < 24; $i++) {
            $this->getJson(route('sites.onboarding.status', $site))->assertOk();
        }
        $this->getJson(route('sites.onboarding.status', $site))->assertStatus(429);

        $this->travel(61)->seconds();
        $this->getJson(route('sites.onboarding.status', $site))->assertOk();
    }

    public function test_the_test_now_token_keeps_its_own_limit(): void
    {
        $owner = User::factory()->create();
        $site = $this->site($owner);
        $this->actingAs($owner);

        for ($i = 0; $i < 6; $i++) {
            $this->postJson(route('sites.verify.probe', $site))->assertOk();
        }
        $this->postJson(route('sites.verify.probe', $site))->assertStatus(429);
    }

    public function test_the_site_settings_link_to_the_guide_for_its_owner_only(): void
    {
        $owner = User::factory()->create();
        $site = $this->site($owner);

        $this->actingAs($owner)->get(route('sites.edit', $site))->assertInertia(fn (Assert $page) => $page->where('siteLinks.onboarding', route('sites.onboarding', $site, false)));
        $viewer = User::factory()->create();
        $site->members()->attach($viewer, ['role' => 'viewer']);
        $site->forgetRoles();
        $this->actingAs($viewer)->get(route('sites.tracking', $site))->assertInertia(fn (Assert $page) => $page->where('siteLinks.onboarding', null));
    }
}
