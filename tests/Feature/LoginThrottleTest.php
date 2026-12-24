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
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function attempt(string $email, string $password, string $ip)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login', ['email' => $email, 'password' => $password]);
    }

    public function test_one_address_cannot_try_passwords_on_account_after_account(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->attempt("nobody$i@example.test", 'incorrect', '203.0.113.5')->assertStatus(302);
        }

        $this->attempt('nobody20@example.test', 'incorrect', '203.0.113.5')->assertStatus(429);
        $this->attempt('nobody20@example.test', 'incorrect', '203.0.113.6')->assertStatus(302);
    }

    public function test_many_addresses_cannot_keep_guessing_one_account(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 30; $i++) {
            $this->attempt($user->email, 'incorrect', "198.51.100.$i")->assertStatus(302);
        }

        $this->attempt($user->email, 'password', '198.51.100.200')->assertStatus(429);
        $this->assertGuest();
        $this->travel(16)->minutes();
        $this->attempt($user->email, 'password', '198.51.100.200')->assertRedirect('/sites');
    }

    public function test_attempts_from_elsewhere_do_not_lock_the_owner_out_of_a_known_address(): void
    {
        $user = User::factory()->create();
        $this->attempt($user->email, 'password', '192.0.2.10')->assertRedirect('/sites');
        $this->post('/logout');
        for ($i = 0; $i < 30; $i++) {
            $this->attempt($user->email, 'incorrect', "198.51.100.$i");
        }

        $this->attempt($user->email, 'password', '192.0.2.10')->assertRedirect('/sites');
        $this->assertAuthenticatedAs($user);
    }
}
