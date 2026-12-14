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

use App\Analytics\Continuity\ContinuityLog;
use App\Installation\InstallationState;
use App\Models\SiteInvitation;
use App\Models\User;
use App\Models\Website;
use App\Support\SiteRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** The four site roles and what each one may do: the table of SiteRole is the only source (ADR 017). */
class SiteRolesTest extends TestCase
{
    use RefreshDatabase;

    /** The abilities of the site policy, by role: owner and viewer keep exactly what they had before 0.16.0. */
    private const EXPECTED = [
        'owner' => ['view', 'seeSetup', 'manageMeasurement', 'share', 'update', 'delete', 'manageMembers', 'manageApiTokens', 'leave'],
        'analyst' => ['view', 'seeSetup', 'manageMeasurement', 'share', 'leave'],
        'viewer' => ['view', 'seeSetup', 'leave'],
        'client' => ['view', 'leave'],
    ];

    private const ABILITIES = ['view', 'seeSetup', 'manageMeasurement', 'share', 'update', 'delete', 'manageMembers', 'manageApiTokens', 'leave'];

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    public function test_each_role_has_exactly_its_abilities_on_its_site(): void
    {
        foreach (self::EXPECTED as $role => $allowed) {
            $site = Website::factory()->create();
            $user = User::factory()->create();
            $site->members()->attach($user, ['role' => $role]);
            foreach (self::ABILITIES as $ability) {
                $this->assertSame(in_array($ability, $allowed, true), Gate::forUser($user)->allows($ability, $site), "{$role} / {$ability}");
            }
        }
    }

    public function test_a_stranger_and_an_unknown_role_have_no_ability(): void
    {
        $site = Website::factory()->create();
        $stranger = User::factory()->create();
        $odd = User::factory()->create();
        $site->members()->attach($odd, ['role' => 'admin']);
        foreach (self::ABILITIES as $ability) {
            $this->assertFalse(Gate::forUser($stranger)->allows($ability, $site), "stranger / {$ability}");
            $this->assertFalse(Gate::forUser($odd)->allows($ability, $site->fresh()), "unknown role / {$ability}");
        }
    }

    public function test_an_instance_administrator_gets_only_the_rights_of_their_site_role(): void
    {
        $site = Website::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $site->members()->attach($admin, ['role' => 'client']);

        $this->assertTrue(Gate::forUser($admin)->allows('view', $site));
        $this->assertFalse(Gate::forUser($admin)->allows('seeSetup', $site));
        $this->assertFalse(Gate::forUser($admin)->allows('update', $site));
    }

    public function test_roles_are_ranked_and_listed_in_order(): void
    {
        $this->assertSame(['owner', 'analyst', 'viewer', 'client'], SiteRole::values());
        $this->assertTrue(SiteRole::Owner->outranks(SiteRole::Analyst));
        $this->assertTrue(SiteRole::Viewer->outranks(SiteRole::Client));
        $this->assertFalse(SiteRole::Client->outranks(SiteRole::Client));
    }

    public function test_members_and_invitations_store_the_new_roles(): void
    {
        $site = Website::factory()->create();
        $owner = User::factory()->create();
        $site->members()->attach($owner, ['role' => 'owner']);
        foreach (['analyst', 'client'] as $role) {
            $member = User::factory()->create();
            $site->members()->attach($member, ['role' => $role]);
            $this->assertSame($role, $site->fresh()->roleOf($member));
            [$invitation] = SiteInvitation::issue($site, $role.'@example.com', $role, $owner);
            $this->assertSame($role, $invitation->fresh()->role);
        }
    }

    public function test_an_invitation_raises_a_role_and_never_lowers_it(): void
    {
        $site = Website::factory()->create();
        $owner = User::factory()->create();
        $site->members()->attach($owner, ['role' => 'owner']);
        $viewer = User::factory()->create();
        $analyst = User::factory()->create();
        $site->members()->attach($viewer, ['role' => 'viewer']);
        $site->members()->attach($analyst, ['role' => 'analyst']);

        [, $up] = SiteInvitation::issue($site, $viewer->email, 'analyst', $owner);
        $this->actingAs($viewer)->post('/invitations/'.$up)->assertRedirect('/sites/'.$site->id);
        [, $down] = SiteInvitation::issue($site, $analyst->email, 'client', $owner);
        $this->actingAs($analyst)->post('/invitations/'.$down)->assertRedirect('/sites/'.$site->id);

        $this->assertSame('analyst', $site->fresh()->roleOf($viewer));
        $this->assertSame('analyst', $site->fresh()->roleOf($analyst));
    }

    public function test_a_client_gets_the_figures_without_the_continuity_log_and_without_setup_links(): void
    {
        $site = Website::factory()->create();
        $viewer = User::factory()->create();
        $client = User::factory()->create();
        $site->members()->attach($viewer, ['role' => 'viewer']);
        $site->members()->attach($client, ['role' => 'client']);
        app(ContinuityLog::class)->record('consent', $site->id, 'breaks', 'all', ['from' => true, 'to' => false], now($site->timezone)->subDay()->toDateString());

        $this->actingAs($viewer)->get('/sites/'.$site->id.'/overview')->assertOk()
            ->assertInertia(fn ($page) => $page->has('continuity', 1)->where('can.seeSetup', true)->whereNot('siteLinks.tracking', null));
        $this->actingAs($client)->get('/sites/'.$site->id.'/overview')->assertOk()
            ->assertInertia(fn ($page) => $page->where('continuity', [])->where('can.seeSetup', false)->where('can.view', true)
                ->where('siteLinks.tracking', null)->where('siteLinks.team', null)->where('siteLinks.api-tokens', null)->where('siteLinks.edit', null));
    }

    public function test_the_team_page_offers_the_four_roles_with_a_sentence_each(): void
    {
        $site = Website::factory()->create();
        $owner = User::factory()->create();
        $site->members()->attach($owner, ['role' => 'owner']);

        $this->actingAs($owner)->get('/sites/'.$site->id.'/team')->assertOk()
            ->assertInertia(fn ($page) => $page->where('roles.0.value', 'owner')->where('roles.1.value', 'analyst')->where('roles.2.value', 'viewer')->where('roles.3.value', 'client')
                ->where('roles.3.description', fn (string $text): bool => str_contains($text, 'statistics only')));
        $this->actingAs($owner)->post('/sites/'.$site->id.'/invitations', ['email' => 'c@example.com', 'role' => 'client'])->assertSessionHasNoErrors();
        $this->assertSame('client', SiteInvitation::where('email', 'c@example.com')->value('role'));
    }
}
