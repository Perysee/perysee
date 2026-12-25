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
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AiCrawlersTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 10, 24)->setTime(12, 0));
        $this->site = Website::factory()->create();
        $this->key = app(CrawlerStats::class)->issueKey($this->site);
    }

    private function report(array $hits, ?string $key = null)
    {
        return $this->withHeader('Authorization', 'Bearer '.($key ?? $this->key))->postJson('/api/crawls', ['site' => $this->site->public_id, 'hits' => $hits]);
    }

    public function test_hits_add_up_per_robot_page_and_day(): void
    {
        $hit = ['bot' => 'GPTBot', 'path' => '/guide?utm=x', 'count' => 3];
        $this->report([$hit])->assertNoContent();
        $this->report([$hit, ['bot' => 'ClaudeBot', 'path' => '/', 'count' => 1]])->assertNoContent();

        $rows = DB::table('stats_crawler_daily')->orderBy('bot')->get()->map(fn (object $row): array => [$row->bot, $row->path, (int) $row->hits])->all();
        $this->assertSame([['ClaudeBot', '/', 1], ['GPTBot', '/guide', 6]], $rows);
    }

    public function test_a_wrong_key_an_unknown_robot_or_a_huge_count_is_refused(): void
    {
        $hit = ['bot' => 'GPTBot', 'path' => '/', 'count' => 1];
        $this->report([$hit], 'pck_wrong')->assertForbidden();
        $this->report([['bot' => 'EvilBot'] + $hit])->assertStatus(422);
        $this->report([['count' => 100001] + $hit])->assertStatus(422);
        $this->assertSame(0, DB::table('stats_crawler_daily')->count());
    }

    public function test_the_report_counts_robots_and_the_pages_they_read(): void
    {
        $this->report([['bot' => 'GPTBot', 'path' => '/guide', 'count' => 4], ['bot' => 'ClaudeBot', 'path' => '/guide', 'count' => 1], ['bot' => 'GPTBot', 'path' => '/', 'count' => 2]]);
        $owner = User::factory()->create();
        $this->site->members()->attach($owner, ['role' => 'owner']);
        $range = '?from=2026-10-18&to=2026-10-24';

        $this->actingAs($owner)->get('/sites/'.$this->site->id.'/crawlers'.$range)->assertInertia(fn (Assert $page) => $page
            ->where('screen', 'sites.crawlers')->where('report.total', 7)->where('report.bots.0.bot', 'GPTBot')->where('report.bots.0.hits', 6)
            ->where('report.pages.0.path', '/guide')->where('report.pages.0.hits', 5)->where('report.pages.0.bots', 2));
        $this->assertStringContainsString('ClaudeBot', $this->actingAs($owner)->get('/sites/'.$this->site->id.'/crawlers/export'.$range)->streamedContent());
    }
}
