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

use App\Http\Controllers\PixelImageController;
use App\Installation\InstallationState;
use App\Models\Pixel;
use App\Models\Website;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PixelCollectionTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->site = Website::factory()->create(['timezone' => 'Europe/Paris', 'consent_required' => false, 'first_collected_at' => now('UTC'), 'excluded_paths' => ['/private*']]);
    }

    private function pixel(array $attributes = []): Pixel
    {
        return Pixel::create($attributes + ['website_id' => $this->site->id, 'token' => Pixel::newToken(), 'name' => 'Newsletter', 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open']);
    }

    private function load(string $token, string $query = '', array $headers = [])
    {
        return $this->withHeaders($headers + ['User-Agent' => self::BROWSER])->get('/p/'.$token.'.gif'.$query);
    }

    private function assertGif($response): void
    {
        $response->assertOk()->assertHeader('Content-Type', 'image/gif')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertSame(base64_decode(PixelImageController::GIF), $response->getContent());
        $this->assertSame(43, strlen($response->getContent()));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_a_load_is_an_event_of_the_site_and_a_count_of_the_pixel(): void
    {
        $pixel = $this->pixel();

        $this->assertGif($this->load($pixel->token, '?c=december'));

        $event = DB::table('events')->sole();
        $this->assertSame([$this->site->id, 2, 'email_open', 'december', null, 0, 'pageviews'], [(int) $event->website_id, (int) $event->event_type, $event->event_name, $event->utm_campaign, $event->session_key, (int) $event->consent_given, $event->tracking_mode]);
        $day = DB::table('pixel_daily')->sole();
        $this->assertSame([$pixel->id, 'december', 1, 0], [(int) $day->pixel_id, $day->campaign, (int) $day->loads, (int) $day->proxied]);

        $this->load($pixel->token, '?c=december');
        $this->load($pixel->token);
        $this->assertSame(3, DB::table('events')->count());
        $this->assertEqualsCanonicalizing(['december' => 2, '' => 1], DB::table('pixel_daily')->pluck('loads', 'campaign')->map(fn ($loads): int => (int) $loads)->all());
    }

    public function test_a_page_view_pixel_records_its_path_and_follows_the_excluded_paths(): void
    {
        $this->assertGif($this->load($this->pixel(['purpose' => 'page', 'records' => 'pageview', 'event_name' => null, 'path' => '/landing'])->token));
        $event = DB::table('events')->sole();
        $this->assertSame([1, '/landing', null], [(int) $event->event_type, $event->path, $event->event_name]);

        $this->assertGif($this->load($this->pixel(['records' => 'pageview', 'event_name' => null, 'path' => '/private/offer'])->token));
        $this->assertSame(1, DB::table('events')->count());
    }

    public function test_an_unknown_revoked_or_malformed_token_gets_the_same_image_and_records_nothing(): void
    {
        $revoked = $this->pixel(['revoked_at' => now()]);

        foreach ([Pixel::newToken(), $revoked->token, 'short', str_repeat('!', 32)] as $token) {
            $this->assertGif($this->load($token));
        }
        $this->assertSame(0, DB::table('events')->count());
        $this->assertSame(0, DB::table('pixel_daily')->count());
    }

    public function test_a_site_that_requires_consent_records_no_load(): void
    {
        $pixel = $this->pixel();
        $this->site->update(['consent_required' => true]);

        $this->assertGif($this->load($pixel->token));
        $this->assertSame(0, DB::table('events')->count());
    }

    public function test_an_e_mail_pixel_whose_recipients_agreed_is_recorded_with_their_consent_where_the_site_requires_it(): void
    {
        $this->site->update(['consent_required' => true]);
        $agreed = $this->pixel(['consent_basis' => 'recipient', 'consent_attested_at' => now(), 'consent_source' => 'Signup form']);
        $page = $this->pixel(['purpose' => 'page', 'consent_basis' => 'recipient']);

        $this->assertGif($this->load($agreed->token, '?c=december'));
        $this->assertGif($this->load($page->token));

        $event = DB::table('events')->sole();
        $this->assertSame(['email_open', 'december', 1], [$event->event_name, $event->utm_campaign, (int) $event->consent_given]);
        $this->assertSame(1, (int) DB::table('pixel_daily')->where('pixel_id', $agreed->id)->value('loads'));

        // Withdrawn, the attestation no longer opens the site.
        $agreed->update(['consent_basis' => 'none']);
        $this->load($agreed->token);
        $this->assertSame(1, DB::table('events')->count());
    }

    public function test_a_load_of_an_attested_pixel_carries_the_consent_on_any_site(): void
    {
        $this->load($this->pixel(['consent_basis' => 'recipient'])->token);

        $this->assertSame(1, (int) DB::table('events')->value('consent_given'));
    }

    public function test_do_not_track_global_privacy_control_and_robots_are_not_counted(): void
    {
        $pixel = $this->pixel();

        $this->assertGif($this->load($pixel->token, '', ['DNT' => '1']));
        $this->assertGif($this->load($pixel->token, '', ['Sec-GPC' => '1']));
        $this->assertGif($this->load($pixel->token, '', ['User-Agent' => 'Googlebot/2.1']));
        $this->assertGif($this->load($pixel->token, '', ['User-Agent' => '']));
        $this->assertSame(0, DB::table('events')->count());
    }

    public function test_loads_through_a_mail_image_proxy_are_counted_apart(): void
    {
        $pixel = $this->pixel();

        $this->load($pixel->token, '', ['User-Agent' => 'Mozilla/5.0 (Windows NT 5.1; rv:11.0) Gecko Firefox/11.0 (via ggpht.com GoogleImageProxy)']);
        $this->load($pixel->token);

        $day = DB::table('pixel_daily')->sole();
        $this->assertSame([2, 1], [(int) $day->loads, (int) $day->proxied]);
    }

    public function test_a_campaign_outside_the_allowed_characters_is_left_out(): void
    {
        $pixel = $this->pixel();

        $this->load($pixel->token, '?c='.urlencode('<script>'));
        $this->load($pixel->token, '?c='.str_repeat('a', 65));
        $this->load($pixel->token, '?c[]=x');

        $this->assertSame([''], DB::table('pixel_daily')->pluck('campaign')->all());
        $this->assertSame([null, null, null], DB::table('events')->pluck('utm_campaign')->all());
    }

    public function test_the_quota_of_the_collector_applies_per_pixel_and_address(): void
    {
        config(['perysee.collect.rate_limit.max_attempts' => 2]);
        $pixel = $this->pixel();

        for ($i = 0; $i < 4; $i++) {
            $this->assertGif($this->load($pixel->token));
        }
        $this->assertSame(2, DB::table('events')->count());
    }

    public function test_a_load_is_one_read_one_insert_and_one_count_in_one_transaction(): void
    {
        $pixel = $this->pixel();
        $queries = [];
        $transactions = 0;
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });
        Event::listen(TransactionBeginning::class, function () use (&$transactions): void {
            $transactions++;
        });

        $this->load($pixel->token);

        $statements = array_values(array_filter($queries, fn (string $sql): bool => ! preg_match('/^(begin|commit|rollback|savepoint|release)/', $sql)));
        $this->assertCount(3, $statements, implode(' | ', $queries));
        $this->assertStringStartsWith('select', $statements[0]);
        $this->assertStringContainsString('pixels', $statements[0]);
        $this->assertStringStartsWith('insert into', $statements[1]);
        $this->assertStringContainsString('events', $statements[1]);
        $this->assertStringContainsString('pixel_daily', $statements[2]);
        $this->assertSame(1, $transactions);
    }
}
