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
use App\Licensing\Licensing;
use App\Models\User;
use App\Scheduling\CoreTasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SignsLicenses;
use Tests\TestCase;

class LicensePageTest extends TestCase
{
    use RefreshDatabase;
    use SignsLicenses;

    private const KEY = 'pact_placeholder-activation-key';

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->trustLicenseKey();
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function fakeApi(): void
    {
        Http::fake([
            self::LICENSING_API.'/api/v1/installation/activate' => Http::response(['token' => $this->fakeInstallationToken(), 'license' => $this->signedLicense()]),
            self::LICENSING_API.'/api/v1/installation/license*' => Http::response(['license' => $this->signedLicense(['plan' => 'agency'])]),
            self::LICENSING_API.'/api/v1/installation/deactivate' => Http::response(null, 204),
        ]);
    }

    public function test_only_administrators_reach_the_license_screen_and_its_actions(): void
    {
        Http::fake();
        $this->get('/settings/license')->assertRedirect('/login');

        $this->actingAs(User::factory()->create());
        $this->get('/settings/license')->assertForbidden();
        $this->post('/settings/license', ['key' => self::KEY])->assertForbidden();
        $this->post('/settings/license/refresh')->assertForbidden();
        $this->delete('/settings/license')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_an_administrator_activates_refreshes_and_deactivates_the_license(): void
    {
        $this->fakeApi();
        $this->actingAs($this->admin());

        $this->get('/settings/license')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'settings.license')->where('license.state', 'none')
            ->where('links', fn ($links) => ($links['settings.license'] ?? null) === '/settings/license' && ($links['settings.license.refresh'] ?? null) === '/settings/license/refresh'));

        $this->post('/settings/license', ['key' => self::KEY])->assertRedirect('/settings/license')->assertSessionHas('status');
        $response = $this->get('/settings/license');
        $response->assertInertia(fn (Assert $page) => $page->where('license.state', 'valid')->where('license.plan', 'pro'));
        $this->get('/settings/license')->assertInertia(fn (Assert $page) => $page->where('license.local_sites', 0));
        $this->assertStringNotContainsString($this->fakeInstallationToken(), $response->getContent());
        $this->assertStringNotContainsString(self::KEY, json_encode(session()->all()));

        $this->post('/settings/license/refresh')->assertRedirect('/settings/license');
        $this->assertSame('agency', app(Licensing::class)->status()['plan']);

        $this->delete('/settings/license')->assertRedirect('/settings/license')
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'no longer count toward your plan'));
        $this->assertSame('none', app(Licensing::class)->status()['state']);
    }

    public function test_a_refused_key_is_reported_on_the_field(): void
    {
        Http::fake([self::LICENSING_API.'/*' => Http::response(['message' => 'This activation key is not valid.'], 403)]);
        $this->actingAs($this->admin());

        $this->post('/settings/license', ['key' => self::KEY])->assertSessionHasErrors(['key' => 'This activation key is not valid.']);
        $this->post('/settings/license', ['key' => ''])->assertSessionHasErrors('key');
    }

    public function test_the_command_activates_from_a_hidden_prompt_and_reports_the_state(): void
    {
        $this->fakeApi();

        $this->artisan('perysee:license', ['action' => 'activate'])
            ->expectsQuestion('Activation key (created in your Perysee account)', self::KEY)
            ->expectsOutputToContain('valid')
            ->assertSuccessful();
        $this->artisan('perysee:license', ['action' => 'status'])->expectsOutputToContain('pro')->assertSuccessful();
        $this->artisan('perysee:license', ['action' => 'refresh'])->expectsOutputToContain('agency')->assertSuccessful();
        $this->artisan('perysee:license', ['action' => 'deactivate'])->assertSuccessful();
        $this->artisan('perysee:license', ['action' => 'nonsense'])->assertFailed();
    }

    public function test_the_schedule_refreshes_the_license_daily_without_noise_when_none_is_active(): void
    {
        Http::fake();
        $scheduled = app(CoreTasks::class)->find('perysee:license refresh');

        $this->assertNotNull($scheduled);
        $this->assertMatchesRegularExpression('/^\d+ \d+ \* \* \*$/', $scheduled->expression);
        $this->assertSame(0, Artisan::call('perysee:license', ['action' => 'refresh', '--quiet-if-none' => true]));
        $this->assertSame('', trim(Artisan::output()));
        Http::assertNothingSent();
    }
}
