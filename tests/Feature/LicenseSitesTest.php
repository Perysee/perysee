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
use App\Licensing\Licensing;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SignsLicenses;
use Tests\TestCase;

/** Adding or removing a site tells Perysee at once, and warns when the account goes over its plan. */
class LicenseSitesTest extends TestCase
{
    use RefreshDatabase;
    use SignsLicenses;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->trustLicenseKey();
    }

    /** A Pro license (3 sites) last confirmed with the account at $sites, this instance having reported $reported. */
    private function licensed(int $sites, int $reported): void
    {
        $this->holdLicense(['sites' => $sites, 'maxSites' => 3]);
        $state = app(InstanceHealth::class);
        $state->put(Licensing::STATE, ['reported_sites' => $reported] + $state->get(Licensing::STATE));
        Http::fake([self::LICENSING_API.'/api/v1/installation/license*' => Http::response(['license' => $this->signedLicense(['sites' => $sites + 1, 'maxSites' => 3])])]);
    }

    private function createSite(): TestResponse
    {
        return $this->actingAs(User::factory()->create())
            ->post('/sites', ['name' => 'Shop', 'domain' => 'shop.example.com', 'allowed_domains' => '', 'timezone' => 'UTC']);
    }

    public function test_a_site_that_takes_the_account_over_its_plan_warns_and_tells_perysee_at_once(): void
    {
        Website::factory()->count(2)->create();
        $this->licensed(sites: 3, reported: 2);

        $until = now()->addDays(14)->toDateString();
        $this->createSite()->assertSessionHasNoErrors()->assertSessionHas('warning', fn (string $warning): bool => str_contains($warning, 'about 4 sites') && str_contains($warning, 'covers 3') && str_contains($warning, "until {$until}"));

        Http::assertSent(fn (Request $request): bool => $request->url() === self::LICENSING_API.'/api/v1/installation/license?sites=3');
        $this->get('/sites')->assertInertia(fn (Assert $page) => $page->where('flash.warning', fn (?string $warning): bool => str_contains((string) $warning, '4 sites')));
    }

    public function test_a_site_within_the_plan_only_tells_perysee(): void
    {
        Website::factory()->create();
        $this->licensed(sites: 1, reported: 1);

        $this->createSite()->assertSessionMissing('warning');
        Http::assertSent(fn (Request $request): bool => $request->url() === self::LICENSING_API.'/api/v1/installation/license?sites=2');
    }

    public function test_without_a_license_nothing_is_sent_and_nothing_is_said(): void
    {
        Http::fake();
        $this->createSite()->assertSessionMissing('warning');
        Http::assertNothingSent();
    }

    public function test_deleting_a_site_tells_perysee_at_once(): void
    {
        $user = User::factory()->create();
        $site = Website::factory()->create(['domain' => 'old.example.com']);
        $site->members()->attach($user, ['role' => 'owner']);
        Website::factory()->create();
        $this->licensed(sites: 2, reported: 2);

        $this->actingAs($user)->delete('/sites/'.$site->id, ['confirmation' => 'old.example.com'])->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::LICENSING_API.'/api/v1/installation/license?sites=1');
    }

    public function test_the_status_command_tells_the_grace_period_from_the_cut(): void
    {
        $until = now()->utc()->addDays(10)->startOfSecond();
        $this->holdLicense(['sites' => 4, 'maxSites' => 3, 'overLimit' => true, 'overLimitUntil' => $until->toIso8601String()]);
        $this->artisan('perysee:license', ['action' => 'status'])
            ->expectsOutputToContain('Plan: pro (4 sites, the plan covers 3: paid modules until '.$until->toDateString())
            ->doesntExpectOutputToContain('free features only')
            ->assertSuccessful();

        $this->holdLicense(['sites' => 4, 'maxSites' => 3, 'overLimit' => true, 'overLimitUntil' => null]);
        $this->artisan('perysee:license', ['action' => 'status'])
            ->expectsOutputToContain('Plan: pro (4 sites, the plan covers 3: free features only on this instance)')
            ->assertSuccessful();
    }

    public function test_a_site_added_during_the_grace_period_gives_its_end(): void
    {
        Website::factory()->count(3)->create();
        $until = now()->utc()->addDays(5)->startOfSecond();
        $this->holdLicense(['sites' => 4, 'maxSites' => 3, 'overLimit' => true, 'overLimitUntil' => $until->toIso8601String()]);
        $state = app(InstanceHealth::class);
        $state->put(Licensing::STATE, ['reported_sites' => 3] + $state->get(Licensing::STATE));
        Http::fake([self::LICENSING_API.'/api/v1/installation/license*' => Http::response(['license' => $this->signedLicense(['sites' => 5, 'maxSites' => 3])])]);

        $this->createSite()->assertSessionHas('warning', fn (string $warning): bool => str_contains($warning, 'about 5 sites') && str_contains($warning, "until {$until->toDateString()}"));
    }
}
