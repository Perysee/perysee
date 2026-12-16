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

use App\Analytics\Reporting\ReportSections;
use App\Installation\InstallationState;
use App\Models\ApiToken;
use App\Models\Pixel;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiV1PixelsTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    private array $auth;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 12, 16)->setTime(12, 0));
        $this->site = Website::factory()->create(['timezone' => 'Europe/Paris']);
        $owner = User::factory()->create();
        $this->site->members()->attach($owner, ['role' => 'owner']);
        [, $secret] = ApiToken::issue($this->site, $owner, 'Pixels', ['pixels'], 300, null);
        $this->auth = ['Authorization' => 'Bearer '.$secret];
    }

    private function pixel(Website $site, string $name, array $attributes = []): Pixel
    {
        return Pixel::create(['website_id' => $site->id, 'token' => Pixel::newToken(), 'name' => $name, 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open'] + $attributes);
    }

    private function loads(Pixel $pixel, string $date, int $loads, int $proxied = 0, string $campaign = ''): void
    {
        DB::table('pixel_daily')->insert(['website_id' => $pixel->website_id, 'pixel_id' => $pixel->id, 'stat_date' => $date, 'campaign' => $campaign, 'loads' => $loads, 'proxied' => $proxied]);
    }

    public function test_pixels_are_listed_with_their_definition_but_never_their_token(): void
    {
        $newsletter = $this->pixel($this->site, 'Newsletter');
        $this->pixel($this->site, 'Old page', ['purpose' => 'page', 'records' => 'pageview', 'event_name' => null, 'path' => '/noscript', 'revoked_at' => now()]);
        $this->pixel(Website::factory()->create(), 'Foreign pixel');

        $json = $this->getJson('/api/v1/pixels', $this->auth)->assertOk()->json();
        $this->assertSame(['data', 'meta'], array_keys($json));
        $this->assertCount(2, $json['data']);
        $this->assertSame(['id', 'name', 'purpose', 'records', 'event_name', 'path', 'revoked', 'created_at'], array_keys($json['data'][0]));
        $byName = collect($json['data'])->keyBy('name');
        $this->assertSame($newsletter->id, $byName['Newsletter']['id']);
        $this->assertFalse($byName['Newsletter']['revoked']);
        $this->assertTrue($byName['Old page']['revoked']);
        $this->assertSame('/noscript', $byName['Old page']['path']);
        $encoded = json_encode($json);
        $this->assertStringNotContainsString('Foreign pixel', $encoded);
        $this->assertStringNotContainsString($newsletter->token, $encoded, 'the token records loads: reading the API never hands it out');
    }

    public function test_a_pixel_report_gives_its_loads_per_day_the_proxied_part_and_its_campaigns_for_the_period(): void
    {
        $pixel = $this->pixel($this->site, 'Newsletter');
        $this->loads($pixel, '2026-12-01', 99);
        $this->loads($pixel, '2026-12-10', 40, 30, 'december');
        $this->loads($pixel, '2026-12-10', 5, 1);
        $this->loads($pixel, '2026-12-12', 12, 2, 'black-friday');
        $this->loads($pixel, '2026-12-12', 3, 0, 'december');

        $json = $this->getJson("/api/v1/pixels/{$pixel->id}?from=2026-12-10&to=2026-12-13", $this->auth)->assertOk()->json();
        $this->assertSame(['id' => $pixel->id, 'name' => 'Newsletter'], array_intersect_key($json['data']['pixel'], ['id' => 0, 'name' => 0]));
        $this->assertSame(['from' => '2026-12-10', 'to' => '2026-12-13', 'timezone' => 'Europe/Paris'], $json['data']['period']);
        $this->assertSame(['loads' => 60, 'proxied' => 33], $json['data']['totals']);
        $this->assertSame([
            ['date' => '2026-12-10', 'loads' => 45],
            ['date' => '2026-12-11', 'loads' => 0],
            ['date' => '2026-12-12', 'loads' => 15],
            ['date' => '2026-12-13', 'loads' => 0],
        ], $json['data']['series']);
        $this->assertSame([['campaign' => 'december', 'loads' => 43], ['campaign' => 'black-friday', 'loads' => 12]], $json['data']['campaigns']);
        $this->assertSame(1, $json['meta']['api_version']);
    }

    public function test_a_pixel_report_covers_the_last_thirty_days_by_default(): void
    {
        $pixel = $this->pixel($this->site, 'Newsletter');
        $json = $this->getJson("/api/v1/pixels/{$pixel->id}", $this->auth)->assertOk()->json();

        $this->assertCount(30, $json['data']['series']);
        $this->assertSame('2026-12-16', $json['data']['period']['to']);
        $this->assertSame(['loads' => 0, 'proxied' => 0], $json['data']['totals']);
        $this->assertSame([], $json['data']['campaigns']);
    }

    public function test_reading_pixels_needs_the_pixels_scope_and_a_pixel_of_the_site(): void
    {
        $foreign = $this->pixel(Website::factory()->create(), 'Foreign pixel');
        $this->getJson("/api/v1/pixels/{$foreign->id}", $this->auth)->assertNotFound();
        $this->getJson('/api/v1/pixels/abc', $this->auth)->assertNotFound();

        [, $secret] = ApiToken::issue($this->site, null, 'Overview only', ['overview'], 300, null);
        $this->getJson('/api/v1/pixels', ['Authorization' => 'Bearer '.$secret])->assertForbidden();
        $this->assertArrayHasKey('pixels', ReportSections::SCOPES, 'a token can be given the pixels scope');
    }

    public function test_filters_do_not_apply_to_pixels_and_are_refused(): void
    {
        $pixel = $this->pixel($this->site, 'Newsletter');
        $this->getJson("/api/v1/pixels/{$pixel->id}?filters[country][]=FR", $this->auth)->assertUnprocessable();
        $this->getJson("/api/v1/pixels/{$pixel->id}?compare=previous", $this->auth)->assertUnprocessable();
    }
}
