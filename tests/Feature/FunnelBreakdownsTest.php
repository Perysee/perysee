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

use App\Analytics\Insights\FunnelChannels;
use App\Analytics\Insights\FunnelWorth;
use App\Analytics\Insights\JourneyWorth;
use App\Analytics\Reporting\FunnelEngine;
use App\Analytics\Reporting\GettingStarted;
use App\Analytics\Reporting\JourneyReports;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FunnelBreakdownsTest extends TestCase
{
    use RefreshDatabase;

    private const FROM = '2026-10-24 00:00:00';

    private const TO = '2026-10-26 00:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->travelTo(now('UTC')->setDate(2026, 10, 30)->setTime(12, 0));
    }

    /** @param list<string> $actions pages start with a slash, anything else is an event */
    private function visit(array $actions, string $day = '2026-10-24', array $dimensions = []): array
    {
        return array_map(fn (string $action, int $i): array => ['id' => $i + 1, 'event_type' => str_starts_with($action, '/') ? 1 : 2, 'path' => str_starts_with($action, '/') ? $action : '/', 'event_name' => str_starts_with($action, '/') ? null : $action, 'received_at' => $day.sprintf(' 10:%02d:00', $i), 'referrer_host' => null] + $dimensions + ['source_value' => 'google', 'device_type' => 'desktop', 'dimensions_available' => true], $actions, array_keys($actions));
    }

    private function payload(string $kind = 'funnel'): array
    {
        return ['kind' => $kind, 'steps' => [['type' => 'path', 'value' => '/'], ['type' => 'path', 'value' => '/product'], ['type' => 'event', 'value' => 'download']], 'start' => ['type' => 'path', 'value' => '/'], 'from' => self::FROM, 'to' => self::TO, 'filters' => [], 'at' => '2026-10-30 12:00:00', 'timezone' => 'UTC'];
    }

    public function test_funnel_counts_daily_channel_and_device_in_the_same_pass(): void
    {
        $engine = app(FunnelEngine::class);
        $state = [];
        $engine->consume($state, $this->visit(['/', '/product', 'download']), $this->payload());
        $engine->consume($state, $this->visit(['/', '/product']), $this->payload());
        $engine->consume($state, $this->visit(['/'], '2026-10-25', ['source_value' => 'ChatGPT', 'device_type' => 'mobile']), $this->payload());
        $engine->consume($state, $this->visit(['/', '/product', 'download'], '2026-10-25', ['source_value' => 'Direct', 'device_type' => 'robot']), $this->payload());
        $result = $engine->finish($state, $this->payload());

        $this->assertSame(4, $result['entered']);
        $this->assertSame(2, $result['completed']);
        $this->assertSame([['date' => '2026-10-24', 'entries' => 2, 'conversions' => 1, 'rate' => 50.0], ['date' => '2026-10-25', 'entries' => 2, 'conversions' => 1, 'rate' => 50.0]], $result['daily']['series']);
        $this->assertSame(50.0, $result['daily']['average']);
        $channels = array_column($result['by_channel'], null, 'label');
        $this->assertSame(['Search', 'AI assistants', 'Direct'], array_keys($channels));
        $this->assertSame([2, 1, 50.0], [$channels['Search']['entries'], $channels['Search']['conversions'], $channels['Search']['rate']]);
        $this->assertSame(0.0, $channels['AI assistants']['rate']);
        $devices = array_column($result['by_device'], null, 'key');
        $this->assertSame(['desktop', 'mobile', 'unknown'], array_keys($devices));
        $this->assertSame(1, $devices['unknown']['conversions']);
        $this->assertSame([['label' => '/', 'lost' => 1], ['label' => '/product', 'lost' => 1], ['label' => 'Event: download', 'lost' => 0]], $result['lost_per_step']);
    }

    public function test_the_daily_series_follows_the_site_time_zone_and_includes_empty_days(): void
    {
        $payload = ['timezone' => 'Pacific/Auckland', 'from' => '2026-10-23 11:00:00', 'to' => '2026-10-26 11:00:00'] + $this->payload();
        $engine = app(FunnelEngine::class);
        $state = [];
        // 23:30 UTC on the 23rd is 12:30 on the 24th in Auckland (UTC+13 in October).
        $events = $this->visit(['/', '/product', 'download'], '2026-10-23');
        foreach ($events as &$event) {
            $event['received_at'] = '2026-10-23 23:'.substr($event['received_at'], 14);
        }
        unset($event);
        $engine->consume($state, $events, $payload);
        $series = $engine->finish($state, $payload)['daily']['series'];
        $this->assertSame(['2026-10-24', '2026-10-25', '2026-10-26'], array_column($series, 'date'));
        $this->assertSame([1, 0, 0], array_column($series, 'entries'));
        $this->assertNull($series[1]['rate']);
    }

    public function test_sessions_without_dimensions_have_no_channel_but_an_unknown_device(): void
    {
        $engine = app(FunnelEngine::class);
        $state = [];
        $engine->consume($state, $this->visit(['/', '/product'], '2026-10-24', ['dimensions_available' => false]), $this->payload());
        $result = $engine->finish($state, $this->payload());
        $this->assertSame([], $result['by_channel']);
        $this->assertSame(['unknown'], array_column($result['by_device'], 'key'));
    }

    public function test_pending_sessions_are_left_out_of_the_rate(): void
    {
        $engine = app(FunnelEngine::class);
        $payload = ['at' => '2026-10-24 10:05:00'] + $this->payload();
        $state = [];
        $engine->consume($state, $this->visit(['/']), $payload);
        $result = $engine->finish($state, $payload);
        $this->assertSame(1, $result['by_device'][0]['entries']);
        $this->assertNull($result['by_device'][0]['rate']);
    }

    public function test_journey_exposes_the_most_common_complete_paths(): void
    {
        $engine = app(FunnelEngine::class);
        $payload = $this->payload('journey');
        $state = [];
        foreach ([['/', '/product'], ['/', '/product'], ['/', '/product', 'download'], ['/']] as $actions) {
            $engine->consume($state, $this->visit($actions), $payload);
        }
        $result = $engine->finish($state, $payload);
        $this->assertSame(['/', '/product', 'Left'], $result['paths'][0]['labels']);
        $this->assertSame(2, $result['paths'][0]['count']);
        $this->assertSame(50.0, $result['paths'][0]['share']);
        $this->assertSame('left', $result['paths'][0]['end']);
        $this->assertSame([['type' => 'path', 'value' => '/'], ['type' => 'path', 'value' => '/product'], ['type' => 'event', 'value' => 'download']], $result['paths'][1]['steps']);
        $this->assertCount(3, $result['paths']);
        $this->assertArrayHasKey('nodes', $result);
    }

    public function test_journey_paths_are_capped(): void
    {
        $engine = app(FunnelEngine::class);
        $state = [];
        foreach (range(1, 12) as $i) {
            $engine->consume($state, $this->visit(['/', '/p'.$i]), $this->payload('journey'));
        }
        $this->assertCount(FunnelEngine::TOP_PATHS, $engine->finish($state, $this->payload('journey'))['paths']);
    }

    public function test_channels_are_grouped_in_the_closed_list(): void
    {
        $channels = new FunnelChannels;
        foreach (['google' => 'Search', 'www.bing.com' => 'Search', 'claude.ai' => 'AI assistants', 'Direct' => 'Direct', 'linkedin' => 'Social', 'news.ycombinator.com' => 'Social', 'newsletter' => 'Email', 'blog.example.org' => 'Referral', 'notgoogle.com' => 'Referral'] as $source => $channel) {
            $this->assertSame($channel, $channels->channelOf($source), $source);
        }
    }

    public function test_the_funnel_insight_names_the_step_that_loses_most_and_needs_enough_sessions(): void
    {
        $site = Website::factory()->create();
        $payload = $this->payload() + [];
        $result = ['steps' => [['label' => '/', 'count' => 300, 'abandoned' => 40], ['label' => '/product', 'count' => 260, 'abandoned' => 150], ['label' => 'Event: download', 'count' => 110, 'abandoned' => 0]]];
        $worth = app(FunnelWorth::class)->for($site, $payload, $result);
        $this->assertSame('/product is the step to fix', $worth['title']);
        $this->assertSame('split', $worth['chart']['type']);
        $this->assertSame([110, 150], array_column($worth['chart']['series'], 'value'));
        $this->assertSame('Left after /product', $worth['chart']['legend'][1]['label']);
        $this->assertStringContainsString('start_type=path&start_value=%2Fproduct', $worth['action']['url']);
        $this->assertStringStartsWith('/sites/'.$site->id.'/journeys?from=2026-10-24&to=2026-10-25', $worth['action']['url']);
        $result['steps'][1]['abandoned'] = FunnelWorth::MIN_LOST - 1;
        $result['steps'][0]['abandoned'] = 5;
        $this->assertNull(app(FunnelWorth::class)->for($site, $payload, $result));
    }

    private function paths(array $counts): array
    {
        $paths = [];
        foreach ($counts as [$actions, $count]) {
            $paths[json_encode($actions)] = $count;
        }

        return $paths;
    }

    public function test_the_journey_insight_gives_the_reach_the_two_routes_and_a_prefilled_funnel(): void
    {
        $site = Website::factory()->create();
        $paths = $this->paths([[['/', '/product', 'Event: download', ':exit'], 192], [['/', '/product', '/pricing', 'Event: download', ':exit'], 164], [['/', '/product', ':exit'], 344], [['/', ':exit'], 198]]);
        $worth = app(JourneyWorth::class)->for($site, $this->payload('journey'), 898, $paths);
        $this->assertSame('40 % reach download', $worth['title']);
        $this->assertSame([192, 164], array_column($worth['chart']['series'], 'value'));
        $this->assertSame(['Straight from /product', 'Through /pricing'], array_column($worth['chart']['legend'], 'label'));
        $this->assertSame('Turn this path into a funnel', $worth['action']['label']);
        $query = parse_url($worth['action']['url'], PHP_URL_QUERY);
        parse_str($query, $parsed);
        $this->assertSame([['type' => 'path', 'value' => '/'], ['type' => 'path', 'value' => '/product'], ['type' => 'event', 'value' => 'download']], $parsed['steps']);

        $this->assertNull(app(JourneyWorth::class)->for($site, $this->payload('journey'), JourneyWorth::MIN_ENTRIES - 1, $paths));
        $few = $this->paths([[['/', '/product', 'Event: download', ':exit'], JourneyWorth::MIN_REACHED - 1], [['/', ':exit'], 100]]);
        $this->assertNull(app(JourneyWorth::class)->for($site, $this->payload('journey'), 119, $few));
    }

    public function test_the_journey_insight_falls_back_to_a_page_after_the_first_step_when_there_is_no_event(): void
    {
        $site = Website::factory()->create();
        $paths = $this->paths([[['/', '/a', '/pricing', ':exit'], 60], [['/', '/a', ':exit'], 40]]);
        $worth = app(JourneyWorth::class)->for($site, $this->payload('journey'), 100, $paths);
        $this->assertSame('60 % reach /pricing', $worth['title']);
        $this->assertSame(['Reached /pricing', 'Did not reach it'], array_column($worth['chart']['legend'], 'label'));
    }

    public function test_a_finished_report_carries_worth_coverage_notes_and_the_breakdowns(): void
    {
        $site = Website::factory()->create(['tracking_mode' => 'sessions', 'timezone' => 'UTC']);
        for ($i = 0; $i < 25; $i++) {
            foreach (['/' => 1, '/product' => 2] as $path => $minute) {
                DB::table('events')->insert(['website_id' => $site->id, 'received_at' => '2026-10-24 10:0'.$minute.':00', 'path' => $path, 'event_type' => 1, 'session_key' => 's'.$i, 'consent_given' => true, 'dimensions_available' => true, 'source_value' => 'google', 'device_type' => 'mobile']);
            }
        }
        $service = app(JourneyReports::class);
        $job = $service->request($site, ['kind' => 'funnel', 'steps' => [['type' => 'path', 'value' => '/'], ['type' => 'path', 'value' => '/product'], ['type' => 'event', 'value' => 'download']], 'from' => self::FROM, 'to' => self::TO, 'filters' => []]);
        for ($i = 0; $i < 200 && $service->tick(50); $i++) {
        }
        $status = $service->publicStatus(DB::table('journey_reports')->find($job->id));
        $this->assertSame('ready', $status['status']);
        $data = $status['data'];
        $this->assertSame(25, $data['entered']);
        $this->assertSame('/product is the step to fix', $data['worth']['title']);
        $this->assertSame($data['worth'], $service->worth(DB::table('journey_reports')->find($job->id)));
        $this->assertSame(['Search'], array_column($data['by_channel'], 'label'));
        $this->assertSame(['mobile'], array_column($data['by_device'], 'key'));
        $this->assertSame([], $data['coverage']['notes']);
        $this->assertCount(2, $data['daily']['series']);
    }

    public function test_excluded_sessions_are_explained_and_hide_the_rates(): void
    {
        $site = Website::factory()->create(['tracking_mode' => 'sessions']);
        DB::table('events')->insert(['website_id' => $site->id, 'received_at' => '2026-10-24 10:00:00', 'path' => '/', 'event_type' => 1, 'session_key' => 'old', 'consent_given' => true]);
        DB::table('measured_sessions')->insert(['website_id' => $site->id, 'session_key' => 'old', 'first_seen_at' => '2026-10-24 09:00:00', 'last_seen_at' => '2026-10-24 10:00:00']);
        $service = app(JourneyReports::class);
        $job = $service->request($site, ['kind' => 'funnel', 'steps' => [['type' => 'path', 'value' => '/'], ['type' => 'event', 'value' => 'x']], 'from' => self::FROM, 'to' => self::TO, 'filters' => []]);
        for ($i = 0; $i < 20 && $service->tick(5); $i++) {
        }
        $data = $service->publicStatus(DB::table('journey_reports')->find($job->id))['data'];
        $this->assertStringContainsString('1 sessions were left out', $data['coverage']['notes'][0]);
        $this->assertNull($data['daily']['average']);
    }

    public function test_the_funnel_form_accepts_a_prefilled_definition_and_ignores_an_invalid_one(): void
    {
        $owner = User::factory()->create();
        $site = Website::factory()->create();
        $site->members()->attach($owner, ['role' => 'owner']);
        $query = http_build_query(['name' => 'Home to download', 'steps' => [['type' => 'path', 'value' => '/'], ['type' => 'event', 'value' => 'download']]]);
        $this->actingAs($owner)->get('/sites/'.$site->id.'/funnels?'.$query)->assertInertia(fn ($page) => $page->where('prefill.name', 'Home to download')->where('prefill.steps.1.value', 'download'));
        $this->get('/sites/'.$site->id.'/funnels?name=x&steps[0][type]=path&steps[0][value]=/')->assertInertia(fn ($page) => $page->where('prefill', null));
        $this->get('/sites/'.$site->id.'/funnels')->assertInertia(fn ($page) => $page->where('prefill', null));
    }

    public function test_a_journey_can_start_from_a_page_or_an_event(): void
    {
        $owner = User::factory()->create();
        $site = Website::factory()->create(['tracking_mode' => 'sessions']);
        $site->members()->attach($owner, ['role' => 'owner']);
        $this->actingAs($owner)->get('/sites/'.$site->id.'/journeys?start_type=event&start_value=download')->assertInertia(fn ($page) => $page->where('start.type', 'event')->where('start.value', 'download')->where('worth', null));
        $this->get('/sites/'.$site->id.'/journeys?start_type=path&start_value=/pricing')->assertInertia(fn ($page) => $page->where('start.value', '/pricing'));
    }

    public function test_getting_started_reads_the_four_steps_from_real_data(): void
    {
        $site = Website::factory()->create(['first_collected_at' => null]);
        $state = app(GettingStarted::class)->for($site);
        $this->assertSame(['created' => true, 'installed' => false, 'view' => false, 'goal' => false], array_column($state['gettingStarted']['steps'], 'done', 'key'));
        $this->assertSame([1, 4], [$state['gettingStarted']['done'], $state['gettingStarted']['total']]);
        $this->assertStringContainsString('data-site="'.$site->public_id.'"', $state['snippet']['code']);
        $this->assertSame('/guides/tracking', $state['snippet']['guide_url']);

        DB::table('collection_diagnostics')->insert(['website_id' => $site->id, 'bucket_start' => now('UTC')->startOfHour(), 'cause' => 'domain_not_allowed', 'hits' => 2, 'sample_host' => 'x.test', 'first_at' => now('UTC'), 'last_at' => now('UTC')]);
        $this->assertTrue(array_column(app(GettingStarted::class)->for($site)['gettingStarted']['steps'], 'done', 'key')['installed']);

        $site->forceFill(['first_collected_at' => now('UTC')])->save();
        DB::table('goals')->insert(['website_id' => $site->id, 'name' => 'Download', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $state = app(GettingStarted::class)->for($site->fresh());
        $this->assertSame(['created' => true, 'installed' => true, 'view' => true, 'goal' => true], array_column($state['gettingStarted']['steps'], 'done', 'key'));
        $this->assertSame(4, $state['gettingStarted']['done']);
    }
}
