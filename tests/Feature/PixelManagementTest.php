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

use App\Analytics\Maintenance\RetentionPurge;
use App\Installation\InstallationState;
use App\Models\Pixel;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PixelManagementTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->site = Website::factory()->create(['name' => 'Acme', 'timezone' => 'Europe/Paris', 'consent_required' => false]);
        $this->owner = User::factory()->create();
        $this->site->members()->attach($this->owner, ['role' => 'owner']);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->site->members()->attach($user, ['role' => $role]);

        return $user;
    }

    public function test_an_owner_creates_an_e_mail_pixel_and_reads_its_code_and_loads(): void
    {
        $this->actingAs($this->owner)->post("/sites/{$this->site->id}/pixels", ['name' => 'December newsletter', 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open', 'path' => '/ignored'])
            ->assertRedirect("/sites/{$this->site->id}/pixels")->assertSessionHasNoErrors();
        $pixel = Pixel::query()->sole();
        $this->assertSame(['December newsletter', 'email', 'event', 'email_open', null, $this->owner->id], [$pixel->name, $pixel->purpose, $pixel->records, $pixel->event_name, $pixel->path, $pixel->created_by]);
        $this->assertMatchesRegularExpression(Pixel::TOKEN_PATTERN, $pixel->token);
        $today = now('Europe/Paris')->toDateString();
        DB::table('pixel_daily')->insert([
            ['website_id' => $this->site->id, 'pixel_id' => $pixel->id, 'stat_date' => $today, 'campaign' => '', 'loads' => 4, 'proxied' => 1],
            ['website_id' => $this->site->id, 'pixel_id' => $pixel->id, 'stat_date' => $today, 'campaign' => 'december', 'loads' => 6, 'proxied' => 3],
            ['website_id' => $this->site->id, 'pixel_id' => $pixel->id, 'stat_date' => now('Europe/Paris')->subDays(40)->toDateString(), 'campaign' => '', 'loads' => 99, 'proxied' => 0],
        ]);

        $this->get("/sites/{$this->site->id}/pixels")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'sites.pixels')
            ->where('createUrl', "/sites/{$this->site->id}/pixels")
            ->where('pixelBase', rtrim(url('/'), '/'))
            ->where('pixels.0.token', $pixel->token)
            ->where('pixels.0.loads', 10)
            ->where('pixels.0.proxied', 4)
            ->where('pixels.0.last_load', $today)
            ->where('pixels.0.campaigns', [['campaign' => 'december', 'loads' => 6]])
            ->where('pixels.0.revoke_url', "/sites/{$this->site->id}/pixels/{$pixel->id}")
            ->where('siteLinks.pixels', "/sites/{$this->site->id}/pixels"));
    }

    public function test_a_page_view_pixel_needs_a_path_and_an_event_pixel_a_valid_name(): void
    {
        $this->actingAs($this->owner);
        $this->post("/sites/{$this->site->id}/pixels", ['name' => 'Fallback', 'purpose' => 'page', 'records' => 'pageview', 'path' => ''])->assertSessionHasErrors('path');
        $this->post("/sites/{$this->site->id}/pixels", ['name' => 'Fallback', 'purpose' => 'page', 'records' => 'pageview', 'path' => '//evil.example'])->assertSessionHasErrors('path');
        $this->post("/sites/{$this->site->id}/pixels", ['name' => 'Open', 'purpose' => 'email', 'records' => 'event', 'event_name' => '1 open'])->assertSessionHasErrors('event_name');
        $this->post("/sites/{$this->site->id}/pixels", ['name' => 'Open', 'purpose' => 'fax', 'records' => 'event', 'event_name' => 'open'])->assertSessionHasErrors('purpose');
        $this->post("/sites/{$this->site->id}/pixels", ['name' => 'Fallback', 'purpose' => 'page', 'records' => 'pageview', 'path' => '/no-js', 'event_name' => 'ignored'])->assertSessionHasNoErrors();
        $this->assertSame([['/no-js', null]], Pixel::query()->get(['path', 'event_name'])->map(fn (Pixel $pixel): array => [$pixel->path, $pixel->event_name])->all());
    }

    public function test_a_site_has_at_most_fifty_active_pixels(): void
    {
        foreach (range(1, 50) as $i) {
            Pixel::create(['website_id' => $this->site->id, 'token' => Pixel::newToken(), 'name' => "P{$i}", 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open']);
        }
        $this->actingAs($this->owner)->post("/sites/{$this->site->id}/pixels", ['name' => 'One more', 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open'])->assertSessionHasErrors('name');
        $this->assertSame(50, Pixel::count());
    }

    public function test_revoking_stops_the_pixel_and_keeps_its_row(): void
    {
        $pixel = Pixel::create(['website_id' => $this->site->id, 'token' => Pixel::newToken(), 'name' => 'Old', 'purpose' => 'other', 'records' => 'event', 'event_name' => 'pixel_load']);

        $this->actingAs($this->owner)->delete("/sites/{$this->site->id}/pixels/{$pixel->id}")->assertRedirect("/sites/{$this->site->id}/pixels");
        $this->assertNotNull($pixel->fresh()->revoked_at);
        $this->get("/sites/{$this->site->id}/pixels")->assertInertia(fn (Assert $page) => $page->where('pixels.0.revoke_url', null)->whereNot('pixels.0.revoked_at', null));
    }

    public function test_analysts_manage_viewers_read_clients_and_outsiders_never_see_them(): void
    {
        $pixel = Pixel::create(['website_id' => $this->site->id, 'token' => Pixel::newToken(), 'name' => 'Shared', 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open']);
        $payload = ['name' => 'X', 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open'];

        $this->actingAs($this->member('analyst'))->post("/sites/{$this->site->id}/pixels", $payload)->assertSessionHasNoErrors();

        $this->actingAs($this->member('viewer'))->get("/sites/{$this->site->id}/pixels")->assertOk()->assertInertia(fn (Assert $page) => $page->where('createUrl', null)->where('pixels.1.revoke_url', null)->where('pixels.1.token', $pixel->token));
        $this->post("/sites/{$this->site->id}/pixels", $payload)->assertForbidden();
        $this->delete("/sites/{$this->site->id}/pixels/{$pixel->id}")->assertForbidden();

        $client = $this->member('client');
        $this->actingAs($client)->get("/sites/{$this->site->id}/pixels")->assertForbidden();
        $this->get('/pixels')->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get("/sites/{$this->site->id}/pixels")->assertForbidden();

        $other = Website::factory()->create();
        $this->actingAs($this->owner)->delete("/sites/{$other->id}/pixels/{$pixel->id}")->assertForbidden();
        $this->assertNull($pixel->fresh()->revoked_at);
        $this->assertSame(2, Pixel::count());
    }

    public function test_the_workspace_lists_the_active_pixels_of_the_sites_whose_setup_the_person_sees(): void
    {
        $mine = Pixel::create(['website_id' => $this->site->id, 'token' => Pixel::newToken(), 'name' => 'Mine', 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open']);
        Pixel::create(['website_id' => $this->site->id, 'token' => Pixel::newToken(), 'name' => 'Gone', 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open', 'revoked_at' => now()]);
        Pixel::create(['website_id' => Website::factory()->create()->id, 'token' => Pixel::newToken(), 'name' => 'Theirs', 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open']);

        $this->actingAs($this->owner)->get('/pixels')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'pixels')
            ->where('pixels', fn ($pixels) => collect($pixels)->pluck('name')->all() === ['Mine'])
            ->where('pixels.0.site.url', "/sites/{$this->site->id}/pixels")
            ->where('pixels.0.id', $mine->id)
            ->where('links.pixels', '/pixels'));
    }

    public function test_the_page_says_when_the_site_requires_consent(): void
    {
        $this->site->update(['consent_required' => true]);

        $this->actingAs($this->owner)->get("/sites/{$this->site->id}/pixels")->assertInertia(fn (Assert $page) => $page->where('consentRequired', true));
    }

    public function test_the_loads_leave_with_the_statistics_and_with_the_site(): void
    {
        $pixel = Pixel::create(['website_id' => $this->site->id, 'token' => Pixel::newToken(), 'name' => 'P', 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open']);
        DB::table('pixel_daily')->insert([
            ['website_id' => $this->site->id, 'pixel_id' => $pixel->id, 'stat_date' => '2020-01-01', 'campaign' => '', 'loads' => 1, 'proxied' => 0],
            ['website_id' => $this->site->id, 'pixel_id' => $pixel->id, 'stat_date' => now()->toDateString(), 'campaign' => '', 'loads' => 1, 'proxied' => 0],
        ]);

        $deleted = app(RetentionPurge::class)->purge('stats', now()->subYear(), 100, 5);

        $this->assertSame(1, $deleted['pixel_daily']);
        $this->assertSame([now()->toDateString()], DB::table('pixel_daily')->pluck('stat_date')->map(fn ($date): string => substr((string) $date, 0, 10))->all());
    }
}
