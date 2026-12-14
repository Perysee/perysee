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
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

// A screen that cannot load in the browser of a member is written to the log of the instance: the error screen
// tells to read it, and the console of a phone is out of reach.
class ClientErrorReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    public function test_a_screen_that_could_not_load_is_written_to_the_log_with_its_page_and_browser(): void
    {
        $user = User::factory()->create();
        Log::spy();

        $this->actingAs($user)->withHeader('User-Agent', 'Mozilla/5.0 (iPhone)')->postJson('/client-errors', [
            'name' => 'TypeError', 'message' => 'Importing a module script failed.', 'screen' => 'sites.goals.index', 'url' => 'https://stats.test/sites/1/goals',
        ])->assertNoContent();

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message, 'could not load')
            && $context === ['name' => 'TypeError', 'message' => 'Importing a module script failed.', 'screen' => 'sites.goals.index', 'url' => 'https://stats.test/sites/1/goals', 'user' => $user->id, 'browser' => 'Mozilla/5.0 (iPhone)']);
    }

    public function test_reports_are_for_signed_in_members_bounded_and_limited(): void
    {
        $this->postJson('/client-errors', ['message' => 'x'])->assertUnauthorized();
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/client-errors', ['message' => str_repeat('x', 501)])->assertUnprocessable();
        // The refused report counts too: ten a minute in all.
        for ($i = 0; $i < 9; $i++) {
            $this->actingAs($user)->postJson('/client-errors', ['message' => "m$i"])->assertNoContent();
        }
        $this->actingAs($user)->postJson('/client-errors', ['message' => 'one more'])->assertTooManyRequests();
    }

    public function test_the_workspace_gives_the_address_of_the_report(): void
    {
        $this->actingAs(User::factory()->create())->get('/sites')->assertInertia(fn (Assert $page) => $page->where('links.client-errors', '/client-errors'));
    }
}
