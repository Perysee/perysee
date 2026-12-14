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
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Website;
use App\Modules\BrandName;
use App\Modules\ModuleExtensions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleBrandingPerSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        // An agency brand for the instance, and the brand of a client on the sites named "Client …".
        app(ModuleExtensions::class)->brand('demo', fn (?Website $site = null): array => $site && str_starts_with($site->name, 'Client')
            ? ['name' => $site->name.' Analytics', 'logo' => '/modules/demo/'.$site->id.'.png', 'logo_dark' => '/modules/demo/'.$site->id.'-dark.png', 'favicon' => '/modules/demo/'.$site->id.'-icon.png', 'accent' => '#12ab34']
            : ['name' => 'Agency', 'favicon' => 'javascript:alert(1)', 'logo_dark' => 'https://cdn.example.com/dark.svg']);
    }

    public function test_the_brand_resolver_receives_the_site_being_viewed(): void
    {
        $user = User::factory()->create();
        $client = Website::factory()->create(['name' => 'Client One']);
        $own = Website::factory()->create(['name' => 'Own site']);
        $client->members()->attach($user, ['role' => 'owner']);
        $own->members()->attach($user, ['role' => 'owner']);

        $this->actingAs($user)->get('/sites/'.$client->id)->assertInertia(fn (Assert $page) => $page->where('branding', [
            'name' => 'Client One Analytics', 'logo' => '/modules/demo/'.$client->id.'.png', 'accent' => '#12ab34',
            'logo_dark' => '/modules/demo/'.$client->id.'-dark.png', 'favicon' => '/modules/demo/'.$client->id.'-icon.png',
        ]));
        $this->get('/sites/'.$own->id)->assertInertia(fn (Assert $page) => $page->where('branding.name', 'Agency'));
    }

    public function test_the_instance_brand_keeps_only_safe_favicon_and_dark_logo(): void
    {
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('branding', [
            'name' => 'Agency', 'logo' => null, 'accent' => null, 'logo_dark' => 'https://cdn.example.com/dark.svg', 'favicon' => null,
        ]));
    }

    public function test_a_public_share_link_wears_the_brand_of_its_site_and_its_favicon(): void
    {
        $client = Website::factory()->create(['name' => 'Client Two']);
        [, $token] = ShareLink::issue($client, null, 'Report', ['overview'], null, null);

        $this->get('/s/'.$token)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Share/Show')->where('branding.name', 'Client Two Analytics'))
            ->assertSee('/modules/demo/'.$client->id.'-icon.png', false);
    }

    public function test_the_first_paint_already_wears_the_brand_colour_and_an_unbranded_page_has_no_override(): void
    {
        $user = User::factory()->create();
        $client = Website::factory()->create(['name' => 'Client Four']);
        $own = Website::factory()->create(['name' => 'Own site']);
        $client->members()->attach($user, ['role' => 'owner']);
        $own->members()->attach($user, ['role' => 'owner']);

        $this->actingAs($user)->get('/sites/'.$client->id)->assertOk()
            ->assertSee('<style id="perysee-accent">'.\App\Support\BrandCss::accent('#12ab34').'</style>', false);
        $this->get('/sites/'.$own->id)->assertOk()->assertDontSee('id="perysee-accent"', false);
    }

    public function test_emails_name_the_brand_of_their_site_or_of_the_instance(): void
    {
        $client = Website::factory()->create(['name' => 'Client Three']);

        $this->assertSame('Client Three Analytics', app(BrandName::class)->for($client));
        $this->assertSame('Agency', app(BrandName::class)->for(null));
    }
}
