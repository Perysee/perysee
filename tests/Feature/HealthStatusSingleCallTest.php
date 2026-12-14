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

use App\Analytics\Ingestion\Geolocation;
use App\Installation\InstallationState;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HealthStatusSingleCallTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_and_storage_reads_the_country_database_status_once(): void
    {
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $counter = new class extends Geolocation
        {
            public int $calls = 0;

            public function status(): array
            {
                $this->calls++;

                return parent::status();
            }
        };
        $this->app->instance(Geolocation::class, $counter);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get('/settings/data')->assertInertia(fn (Assert $page) => $page
            ->has('geolocation.available')
            ->has('health.geolocation.available'));

        $this->assertSame(1, $counter->calls);
    }
}
