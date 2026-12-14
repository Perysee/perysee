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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** One place per setting: the settings area holds what Instance health used to, and Health only watches. */
class SettingsAreaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_data_and_storage_holds_the_retention_the_quota_the_budget_and_the_country_database(): void
    {
        $this->actingAs($this->admin())->get('/settings/data')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'settings.data')
            ->has('health.raw_retention_days')
            ->has('health.storage_budget.mode')
            ->has('health.storage_projection')
            ->has('geolocation.available')
            ->where('links', fn ($links) => ($links['settings.data'] ?? null) === '/settings/data'
                && isset($links['health.update'], $links['health.storage'], $links['health.storage.budget'], $links['health.geolocation'])));
    }

    public function test_updates_holds_the_software_update(): void
    {
        $this->actingAs($this->admin())->get('/settings/updates')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'settings.updates')
            ->where('softwareUpdate.current', config('perysee.version'))
            ->where('links', fn ($links) => ($links['settings.updates'] ?? null) === '/settings/updates'));
    }

    public function test_health_only_watches_the_instance(): void
    {
        $this->actingAs($this->admin())->get('/health')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'health')
            ->has('health.heartbeat')
            ->has('cron')
            ->missing('geolocation')
            ->missing('softwareUpdate'));
    }

    public function test_a_form_moved_out_of_health_comes_back_to_its_new_page(): void
    {
        $this->actingAs($this->admin())->from('/settings/data')
            ->put('/health/storage', ['storage_quota_mib' => 100])
            ->assertRedirect('/settings/data');
    }

    public function test_instance_pages_stay_for_administrators_and_settings_opens_a_member_s_own_account(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/settings/data')->assertForbidden();
        $this->get('/settings/updates')->assertForbidden();
        $this->get('/settings')->assertRedirect('/account/password');
    }
}
