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
use App\Mail\MailSettings;
use App\Mail\SiteInvitationMail;
use App\Models\User;
use App\Models\Website;
use App\Modules\ModuleExtensions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** A person who is only a client of their sites gets a lighter interface: their sites and their statistics (ADR 017). */
class ClientPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        // The agency brand for the instance, and the brand of each client on the sites named "<Client> …".
        app(ModuleExtensions::class)->brand('demo', fn (?Website $site = null): array => $site && preg_match('/^(Acme|Globex) /', $site->name, $match)
            ? ['name' => $match[1].' Analytics', 'accent' => $match[1] === 'Acme' ? '#aa0000' : '#00aa00']
            : ['name' => 'Agency']);
    }

    private function client(string ...$sites): array
    {
        $user = User::factory()->create();
        $websites = [];
        foreach ($sites as $name) {
            $site = Website::factory()->create(['name' => $name]);
            $site->members()->attach($user, ['role' => 'client']);
            $site->members()->attach(User::factory()->create(), ['role' => 'owner']);
            $websites[] = $site;
        }

        return [$user, ...$websites];
    }

    public function test_a_client_reaches_no_instance_page_nor_any_page_outside_their_sites(): void
    {
        [$client, $site] = $this->client('Acme Shop');
        $this->actingAs($client);

        foreach (['/settings', '/settings/data', '/settings/updates', '/settings/mail', '/settings/license', '/settings/modules', '/settings/security', '/health', '/health/audit', '/sites/create', '/pixels', '/guides/installation'] as $path) {
            $this->get($path)->assertForbidden();
        }
        $this->post('/sites', ['name' => 'Mine', 'domain' => 'mine.example'])->assertForbidden();
        $this->assertSame(1, Website::count());
        $this->get('/dashboard')->assertRedirect('/sites');
        foreach (['tracking', 'tracking/verify', 'team', 'api-tokens', 'sharing', 'edit'] as $page) {
            $this->get('/sites/'.$site->id.'/'.$page)->assertForbidden();
        }
        $this->get('/sites/'.$site->id)->assertOk();
        $this->get('/sites/'.$site->id.'/pages')->assertOk();
        $this->get('/sites/'.$site->id.'/goals')->assertOk();
        $this->get('/account/security')->assertOk();
    }

    public function test_the_portal_shell_is_shared_and_lists_only_the_sites_of_the_client(): void
    {
        [$client, $site] = $this->client('Acme Shop', 'Acme Blog');
        Website::factory()->create(['name' => 'Someone else']);

        $this->actingAs($client)->get('/sites')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('auth.portal', true)
            ->has('websites.data', 2)
            ->where('modules.navigation', ['workspace' => [], 'admin' => [], 'site' => []]));
    }

    public function test_the_home_of_a_client_wears_the_brand_of_their_first_site_and_each_site_its_own(): void
    {
        [$client, $globex, $acme] = $this->client('Globex Store', 'Acme Shop');

        $this->actingAs($client)->get('/sites')->assertInertia(fn (Assert $page) => $page->where('branding.name', 'Acme Analytics'));
        $this->get('/sites/'.$globex->id)->assertInertia(fn (Assert $page) => $page->where('branding.name', 'Globex Analytics')->where('branding.accent', '#00aa00'));
        $this->get('/sites/'.$acme->id)->assertInertia(fn (Assert $page) => $page->where('branding.name', 'Acme Analytics'));
        // The sign-in page keeps the brand of the instance, the agency's.
        auth()->logout();
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('branding.name', 'Agency'));
    }

    public function test_a_member_with_another_role_somewhere_keeps_the_full_interface(): void
    {
        [$client, $site] = $this->client('Acme Shop');
        Website::factory()->create()->members()->attach($client, ['role' => 'viewer']);

        $this->actingAs($client)->get('/sites')->assertInertia(fn (Assert $page) => $page->where('auth.portal', false));
        $this->get('/dashboard')->assertOk();
        $this->get('/sites/'.$site->id.'/tracking')->assertForbidden();
    }

    public function test_an_administrator_invited_as_a_client_keeps_the_instance_pages_and_only_client_rights_on_that_site(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $site = Website::factory()->create();
        $site->members()->attach($admin, ['role' => 'client']);

        $this->actingAs($admin)->get('/sites')->assertInertia(fn (Assert $page) => $page->where('auth.portal', false));
        $this->get('/settings')->assertOk();
        $this->get('/sites/'.$site->id.'/tracking')->assertForbidden();
        $this->get('/sites/'.$site->id.'/team')->assertForbidden();
    }

    public function test_a_client_removed_from_a_site_loses_it_at_the_next_request_of_the_same_session(): void
    {
        [$client, $site, $other] = $this->client('Acme Shop', 'Acme Blog');
        $this->actingAs($client)->get('/sites/'.$site->id)->assertOk();

        $site->members()->detach($client->id);

        $this->get('/sites/'.$site->id)->assertForbidden();
        $this->get('/api/sites/'.$site->id.'/overview')->assertForbidden();
        $this->get('/sites/'.$other->id)->assertOk();
    }

    public function test_inviting_a_client_names_the_role_and_warns_when_the_address_is_an_administrator(): void
    {
        Mail::fake();
        app(MailSettings::class)->save(['enabled' => true, 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'starttls', 'username' => 'u', 'password' => 'a-long-enough-password', 'from_address' => 'noreply@example.com', 'from_name' => 'Acme']);
        $site = Website::factory()->create(['name' => 'Acme Shop']);
        $owner = User::factory()->create();
        $site->members()->attach($owner, ['role' => 'owner']);
        User::factory()->create(['email' => 'boss@example.com', 'is_admin' => true]);

        $this->actingAs($owner)->post('/sites/'.$site->id.'/invitations', ['email' => 'client@example.com', 'role' => 'client'])->assertSessionHasNoErrors()->assertSessionMissing('warning');
        Mail::assertSent(SiteInvitationMail::class, fn (SiteInvitationMail $mail): bool => str_contains($mail->render(), 'as a client') && str_contains($mail->render(), 'Acme Analytics'));
        $this->post('/sites/'.$site->id.'/invitations', ['email' => 'boss@example.com', 'role' => 'client'])->assertSessionHasNoErrors()->assertSessionHas('warning');
    }
}
