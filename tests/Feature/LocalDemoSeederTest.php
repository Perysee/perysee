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

use App\Models\User;
use App\Models\Website;
use Database\Seeders\LocalDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeding_is_repeatable_and_keeps_existing_accounts(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $password = $admin->password;
        $this->seed(LocalDemoSeeder::class);
        $this->seed(LocalDemoSeeder::class);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('websites', 3);
        $this->assertSame($password, $admin->fresh()->password);
        $this->assertCount(3, $admin->websites);
        $this->assertSame(['pageviews', 'sessions', 'sessions'], Website::orderBy('tracking_mode')->pluck('tracking_mode')->all());
    }

    public function test_production_refuses_demo_data(): void
    {
        $this->app->instance('env', 'production');
        $this->expectException(\RuntimeException::class);
        $this->app->make(LocalDemoSeeder::class)->run();
    }
}
