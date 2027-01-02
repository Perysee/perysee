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

use App\Analytics\Ingestion\CrawlerStats;
use App\Installation\InstallationState;
use App\Models\Pixel;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BotFilteringTest extends TestCase
{
    use RefreshDatabase;

    private const ROBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1)';

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function payload(Website $site, array $extra = []): array
    {
        return array_merge(['v' => 1, 'site' => $site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => $site->domain, 'path' => '/', 'consent' => true], $extra);
    }

    private function filed(Website $site): int
    {
        return (int) DB::table('collection_diagnostics')->where('website_id', $site->id)->where('cause', 'bot')->sum('hits');
    }

    public function test_the_collector_refuses_a_robot_and_says_why(): void
    {
        $site = Website::factory()->create();
        $this->withHeaders(['Origin' => 'https://'.$site->domain, 'User-Agent' => self::ROBOT]);

        $this->postJson('/api/collect', $this->payload($site))->assertForbidden();
        $this->postJson('/api/collect', [$this->payload($site), $this->payload($site)])->assertForbidden();

        $this->assertDatabaseCount('events', 0);
        $this->assertSame(2, $this->filed($site));
    }

    public function test_vitals_refuse_a_robot(): void
    {
        $site = Website::factory()->create(['track_vitals' => true]);

        $this->withHeaders(['Origin' => 'https://'.$site->domain, 'User-Agent' => self::ROBOT])
            ->postJson('/api/vitals', ['site' => $site->public_id, 'host' => $site->domain, 'path' => '/', 'consent' => true, 'lcp' => 'g'])->assertForbidden();

        $this->assertDatabaseCount('stats_vital_daily', 0);
        $this->assertSame(1, $this->filed($site));
    }

    public function test_a_pixel_loaded_by_a_headless_browser_is_not_counted(): void
    {
        $site = Website::factory()->create(['consent_required' => false]);
        $pixel = Pixel::create(['website_id' => $site->id, 'token' => Pixel::newToken(), 'name' => 'Newsletter', 'purpose' => 'email', 'records' => 'event', 'event_name' => 'email_open']);

        $this->withHeader('User-Agent', 'Mozilla/5.0 HeadlessChrome/140.0')->get('/p/'.$pixel->token.'.gif')->assertOk();

        $this->assertDatabaseCount('events', 0);
        $this->assertSame(1, $this->filed($site));
    }

    public function test_the_ai_crawler_counts_are_still_accepted_from_a_server(): void
    {
        $site = Website::factory()->create();
        $key = app(CrawlerStats::class)->issueKey($site);

        $this->withHeaders(['User-Agent' => 'curl/8.5.0', 'Authorization' => 'Bearer '.$key])
            ->postJson('/api/crawls', ['site' => $site->public_id, 'hits' => [['bot' => 'GPTBot', 'path' => '/', 'count' => 3]]])->assertNoContent();
    }
}
