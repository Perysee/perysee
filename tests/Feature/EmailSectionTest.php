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
use App\Models\Pixel;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmailSectionTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->site = Website::factory()->create(['name' => 'Acme', 'timezone' => 'UTC', 'consent_required' => false]);
        $this->owner = User::factory()->create();
        $this->site->members()->attach($this->owner, ['role' => 'owner']);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->site->members()->attach($user, ['role' => $role]);

        return $user;
    }

    private function pixel(string $purpose = 'email'): Pixel
    {
        return Pixel::create(['website_id' => $this->site->id, 'token' => Pixel::newToken(), 'name' => ucfirst($purpose), 'purpose' => $purpose, 'records' => 'event', 'event_name' => 'load']);
    }

    private function loads(Pixel $pixel, string $date, string $campaign, int $loads, int $proxied = 0): void
    {
        DB::table('pixel_daily')->insert(['website_id' => $this->site->id, 'pixel_id' => $pixel->id, 'stat_date' => $date, 'campaign' => $campaign, 'loads' => $loads, 'proxied' => $proxied]);
    }

    public function test_the_e_mail_section_reports_each_campaign_with_its_opens_and_the_visits_of_its_links(): void
    {
        $newsletter = $this->pixel();
        $this->loads($newsletter, '2026-10-20', 'december', 10, 4);
        $this->loads($newsletter, '2026-10-21', 'december', 5, 1);
        $this->loads($newsletter, '2026-10-21', '', 2);
        $this->loads($this->pixel('page'), '2026-10-21', 'december', 50);
        $this->loads($newsletter, '2026-09-01', 'december', 99);
        DB::table('stats_dimension_daily')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-10-21', 'dimension_type' => 'campaign', 'dimension_hash' => hash('sha256', 'december'), 'dimension_value' => 'december', 'metric_count' => 7]);

        $this->actingAs($this->owner)->get("/sites/{$this->site->id}/emails?from=2026-10-20&to=2026-10-22")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('screen', 'sites.emails')
                ->where('emailReport.totals', ['loads' => 17, 'proxied' => 5])
                ->where('emailReport.series', [['date' => '2026-10-20', 'loads' => 10], ['date' => '2026-10-21', 'loads' => 7], ['date' => '2026-10-22', 'loads' => 0]])
                ->where('emailReport.campaigns', [
                    ['campaign' => 'december', 'loads' => 15, 'proxied' => 5, 'visits' => 7],
                    ['campaign' => '', 'loads' => 2, 'proxied' => 0, 'visits' => null],
                ])
                ->where('pixelPage.createUrl', "/sites/{$this->site->id}/pixels")
                ->has('pixelPage.pixels', 2)
                ->where('siteLinks.emails', "/sites/{$this->site->id}/emails")
                ->where('siteLinks.email-links', "/sites/{$this->site->id}/email-links"));
    }

    public function test_readers_see_the_report_and_only_those_who_see_the_setup_see_the_pixels(): void
    {
        $this->pixel();

        $this->actingAs($this->member('client'))->get("/sites/{$this->site->id}/emails")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('pixelPage', null)->has('emailReport.totals'));
        $this->actingAs($this->member('viewer'))->get("/sites/{$this->site->id}/emails")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('pixelPage.createUrl', null)->has('pixelPage.pixels', 1));
        $this->actingAs(User::factory()->create())->get("/sites/{$this->site->id}/emails")->assertForbidden();
    }

    public function test_the_campaign_links_page_opens_for_readers(): void
    {
        $this->actingAs($this->member('client'))->get("/sites/{$this->site->id}/email-links")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('screen', 'sites.email-links')->where('website.id', $this->site->id));
    }

    public function test_the_former_address_of_the_pixels_leads_to_the_e_mail_section_and_the_pixel_actions_come_back_to_it(): void
    {
        $this->actingAs($this->owner)->get("/sites/{$this->site->id}/pixels")->assertRedirect("/sites/{$this->site->id}/emails");
        $this->actingAs($this->owner)->post("/sites/{$this->site->id}/pixels", ['name' => 'News', 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open'])
            ->assertRedirect("/sites/{$this->site->id}/emails");
        $this->actingAs($this->owner)->delete("/sites/{$this->site->id}/pixels/".Pixel::query()->sole()->id)->assertRedirect("/sites/{$this->site->id}/emails");
    }
}
