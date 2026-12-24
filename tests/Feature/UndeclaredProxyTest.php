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

class UndeclaredProxyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function health(string $peer, array $headers = [])
    {
        return $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->withServerVariables(['REMOTE_ADDR' => $peer])->get('/health', $headers);
    }

    public function test_health_names_a_private_proxy_that_is_not_declared(): void
    {
        $this->health('172.18.0.1', ['X-Forwarded-For' => '203.0.113.9'])
            ->assertInertia(fn (Assert $page) => $page->where('undeclaredProxy', '172.18.0.1'));
    }

    public function test_nothing_is_said_of_a_declared_proxy_a_public_peer_or_a_direct_visit(): void
    {
        $none = fn (Assert $page) => $page->where('undeclaredProxy', null);
        $this->health('172.18.0.1')->assertInertia($none);
        $this->health('203.0.113.7', ['X-Forwarded-For' => '198.51.100.1'])->assertInertia($none);
        config(['perysee.trusted_proxies' => ['172.18.0.1']]);
        $this->health('172.18.0.1', ['X-Forwarded-For' => '203.0.113.9'])->assertInertia($none);
    }
}
