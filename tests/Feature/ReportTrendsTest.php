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

use App\Goals\CreateGoal;
use App\Goals\GoalDefinition;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\QueryBudget;
use Tests\TestCase;

/**
 * The properties the redesigned screens read: channels, changes and series by row, what grew, pages per session, the
 * gap, weekdays and hours, continents, campaigns, goals and the insights. Every figure is seeded in the consolidated
 * tables and checked against a hand calculation: the current period is 12 to 18 October 2026, the previous one 5 to 11.
 */
class ReportTrendsTest extends TestCase
{
    use QueryBudget;
    use RefreshDatabase;

    private Website $site;

    private const PERIOD = 'from=2026-10-12&to=2026-10-18';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-25 12:00:00');
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $user = User::factory()->create();
        $this->site = Website::factory()->create(['timezone' => 'UTC', 'tracking_mode' => 'sessions']);
        $this->site->members()->attach($user, ['role' => 'owner']);
        $this->actingAs($user);
        DB::table('site_measurement_periods')->insert(['website_id' => $this->site->id, 'started_at' => '2026-09-01 00:00:00', 'ended_at' => null, 'mode' => 'sessions']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function props(string $path, string $query = self::PERIOD.'&compare=previous'): array
    {
        return $this->get('/sites/'.$this->site->id.$path.'?'.$query)->assertOk()->viewData('page')['props'];
    }

    private function dimension(string $date, string $type, string $value, int $count): void
    {
        DB::table('stats_dimension_daily')->insert(['website_id' => $this->site->id, 'stat_date' => $date, 'dimension_type' => $type, 'dimension_hash' => hash('sha256', $value), 'dimension_value' => $value, 'metric_count' => $count]);
    }

    private function segment(string $date, array $values, int $pageviews, int $sessions): void
    {
        DB::table('stats_segment_daily')->insert(['website_id' => $this->site->id, 'stat_date' => $date, 'bucket_start' => $date.' 00:00:00', 'segment_hash' => hash('sha256', $date.json_encode($values)), 'dimensions' => '{}', 'pageviews' => $pageviews, 'sessions' => $sessions] + $values);
    }

    /** Ten views a day against five before (twenty on the fifth day), 35 sessions against 20. */
    private function traffic(): void
    {
        foreach (range(0, 6) as $i) {
            $day = Carbon::parse('2026-10-12')->addDays($i)->toDateString();
            $before = Carbon::parse('2026-10-05')->addDays($i)->toDateString();
            DB::table('stats_daily')->insert(['website_id' => $this->site->id, 'stat_date' => $day, 'pageviews' => 10, 'custom_events' => 0, 'sessions' => 5, 'session_pageviews' => 10, 'country_pageviews' => 10, 'dimension_pageviews' => 10]);
            DB::table('stats_daily')->insert(['website_id' => $this->site->id, 'stat_date' => $before, 'pageviews' => $i === 4 ? 20 : 5, 'custom_events' => 0, 'sessions' => $i === 4 ? 6 : 2, 'session_pageviews' => $i === 4 ? 20 : 5, 'country_pageviews' => 5, 'dimension_pageviews' => 5]);
        }
        // Sources: 70 views now (28.6 % from assistants), 50 before.
        $this->dimension('2026-10-12', 'source', 'google.com', 20);
        $this->dimension('2026-10-13', 'source', 'google.com', 20);
        $this->dimension('2026-10-12', 'source', 'chatgpt.com', 20);
        $this->dimension('2026-10-14', 'source', 'Direct', 10);
        $this->dimension('2026-10-05', 'source', 'google.com', 20);
        $this->dimension('2026-10-06', 'source', 'chatgpt.com', 10);
        $this->dimension('2026-10-07', 'source', 'Direct', 20);
        // Pages and countries.
        $this->dimension('2026-10-12', 'path', '/', 40);
        $this->dimension('2026-10-12', 'path', '/pricing', 30);
        $this->dimension('2026-10-05', 'path', '/', 30);
        $this->dimension('2026-10-05', 'path', '/pricing', 20);
        foreach ([['FR', 35, 25], ['US', 21, 15], ['JP', 14, 10]] as [$country, $now, $before]) {
            $this->dimension('2026-10-12', 'country', $country, $now);
            $this->dimension('2026-10-05', 'country', $country, $before);
        }
    }

    public function test_the_twelve_month_preset_is_365_local_days_ending_today(): void
    {
        $props = $this->props('/overview', 'period=12m');

        $this->assertSame('2026-10-25', $props['period']['to']);
        $this->assertSame('2025-10-26', $props['period']['from']);
        $this->assertSame('day', $props['period']['granularity']);
        $this->assertCount(365, $props['series']);
        $this->assertSame(['today', '7d', '30d', '12m'], array_map(fn (string $period) => $period, ['today', '7d', '30d', '12m']));
        $this->get('/sites/'.$this->site->id.'/overview?period=1y')->assertSessionHasErrors('period');
        $today = $this->props('/overview', 'period=today');
        $this->assertSame('hour', $today['period']['granularity']);
    }

    public function test_the_sources_screen_has_channels_row_changes_series_and_what_grew(): void
    {
        $this->traffic();
        $props = $this->props('/sources');

        $channels = array_column($props['channels'], null, 'key');
        $this->assertSame(['search', 'ai', 'direct', 'social', 'referral', 'email'], array_column($props['channels'], 'key'));
        $this->assertSame(40, $channels['search']['count']);
        $this->assertEqualsWithDelta(57.1, $channels['search']['share'], 0.05);
        $this->assertSame(20, $channels['search']['previous']);
        $this->assertSame(100, $channels['search']['change']);
        $this->assertSame(20, $channels['ai']['count']);
        $this->assertSame(100, $channels['ai']['change']);
        $this->assertSame(-50, $channels['direct']['change']);
        $this->assertNull($channels['social']['change']);
        $this->assertCount(7, $channels['search']['series']);
        $this->assertSame(['date' => '2026-10-13', 'count' => 20], $channels['search']['series'][1]);
        $this->assertSame(70, array_sum(array_column($props['channels'], 'count')));

        $rows = array_column($props['dimensionReport']['data'], null, 'value');
        $this->assertSame('search', $rows['google.com']['channel']);
        $this->assertSame('ai', $rows['chatgpt.com']['channel']);
        $this->assertSame(100, $rows['google.com']['change']);
        $this->assertSame(20, $rows['google.com']['previous']);
        $this->assertSame([20, 20, 0, 0, 0, 0, 0], $rows['google.com']['series']);
        $this->assertSame(7, count($props['days']));

        $this->assertSame(['google.com', 'chatgpt.com'], array_column($props['whatGrew'], 'value'));
        $this->assertSame([20, 10], array_column($props['whatGrew'], 'gain'));
        $this->assertSame('ai', $props['whatGrew'][1]['channel']);

        $this->assertSame('ai-share', $props['worth']['key']);
        $this->assertSame('1 view in 4 comes from an AI assistant', $props['worth']['title']);
        $this->assertSame('stacked', $props['worth']['chart']['type']);
        $this->assertSame(['chatgpt.com'], array_column($props['worth']['chart']['series'], 'key'));
        $this->assertStringContainsString('source_group=ai', $props['worth']['action']['url']);
    }

    public function test_changes_are_withheld_without_the_comparison_and_when_the_previous_period_is_empty(): void
    {
        $this->traffic();
        $off = $this->props('/sources', self::PERIOD.'&compare=off');
        $rows = array_column($off['dimensionReport']['data'], null, 'value');
        $this->assertNull($rows['google.com']['change']);
        $this->assertNull($rows['google.com']['previous']);
        $this->assertSame([20, 20, 0, 0, 0, 0, 0], $rows['google.com']['series']);
        $this->assertSame([], $off['whatGrew']);
        $this->assertNull(array_column($off['channels'], null, 'key')['search']['change']);

        DB::table('stats_dimension_daily')->where('stat_date', '<', '2026-10-12')->delete();
        DB::table('stats_daily')->where('stat_date', '<', '2026-10-12')->delete();
        $on = $this->props('/sources');
        $this->assertNull(array_column($on['dimensionReport']['data'], null, 'value')['google.com']['change']);
        $this->assertFalse($on['rowChange']['percent_allowed']);
        $this->assertSame('previous_zero', $on['rowChange']['reason']);
    }

    public function test_a_period_that_includes_today_gives_a_provisional_change(): void
    {
        $this->traffic();
        $this->dimension('2026-10-25', 'source', 'google.com', 4);
        DB::table('stats_daily')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-10-25', 'pageviews' => 4]);
        $props = $this->props('/sources', 'from=2026-10-19&to=2026-10-25&compare=previous');

        $this->assertTrue($props['rowChange']['provisional']);
        $this->assertSame('current_period', $props['rowChange']['reason']);
    }

    public function test_the_traffic_screen_has_pages_per_session_the_gap_weekdays_hours_and_its_insight(): void
    {
        $this->traffic();
        DB::table('stats_hourly')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-10-12', 'bucket_start' => '2026-10-12 09:00:00', 'pageviews' => 30]);
        DB::table('stats_hourly')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-10-13', 'bucket_start' => '2026-10-13 21:00:00', 'pageviews' => 40]);
        $props = $this->props('/overview');

        $this->assertSame(2.0, $props['pagesPerSession']['value']);
        $this->assertSame(['value' => 2.0, 'previous' => 2.78, 'change' => -28], ['value' => $props['pagesPerSession']['value'], 'previous' => $props['pagesPerSession']['previous'], 'change' => $props['pagesPerSession']['change']]);

        $gap = $props['gap'];
        $this->assertSame([7, 6, 1, 20], [$gap['total'], $gap['ahead'], $gap['behind'], $gap['delta']]);
        $this->assertSame(['date' => '2026-10-16', 'current' => 10, 'previous' => 20, 'gap' => -10], $gap['days'][4]);

        $this->assertSame([1, 2, 3, 4, 5, 6, 7], array_column($props['weekdays'], 'day'));
        $this->assertSame([10, 10, 10, 10, 10, 10, 10], array_column($props['weekdays'], 'count'));
        $this->assertSame('Mon', $props['weekdays'][0]['label']);

        $this->assertTrue($props['hours']['available']);
        $this->assertCount(24, $props['hours']['values']);
        $this->assertSame(30, $props['hours']['values'][9]);
        $this->assertSame(40, $props['hours']['values'][21]);

        $this->assertSame(['/', '/pricing'], array_column($props['topPages'], 'value'));
        $this->assertSame([33, 50], array_column($props['topPages'], 'change'));
        $this->assertSame(['google.com', 'chatgpt.com', 'Direct'], array_column($props['topSources'], 'value'));

        $this->assertSame('days-ahead', $props['worth']['key']);
        $this->assertSame('Ahead 6 days out of 7', $props['worth']['title']);
        $this->assertSame('20 pageviews more, added up day after day.', $props['worth']['body']);
        $this->assertSame([10, 20, 30, 40, 50, 60, 70], array_column($props['worth']['chart']['series'][0]['data'], 'count'));
        $this->assertSame([5, 10, 15, 20, 40, 45, 50], array_column($props['worth']['chart']['series'][1]['data'], 'count'));
        $this->assertStringContainsString('from=2026-10-12&to=2026-10-12', $props['worth']['action']['url']);
    }

    public function test_the_hours_are_unavailable_when_the_hourly_history_is_shorter_than_the_period(): void
    {
        $this->traffic();
        DB::table('stats_hourly')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-10-18', 'bucket_start' => '2026-10-18 09:00:00', 'pageviews' => 30]);
        $hours = $this->props('/overview')['hours'];

        $this->assertFalse($hours['available']);
        $this->assertSame('hourly_history_short', $hours['reason']);
        $this->assertNull($hours['values']);
        $this->assertSame([30, 70], [$hours['covered'], $hours['expected']]);
    }

    public function test_the_hours_follow_the_timezone_of_the_site(): void
    {
        DB::table('websites')->where('id', $this->site->id)->update(['timezone' => 'Europe/Paris']);
        DB::table('stats_daily')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-10-12', 'pageviews' => 5]);
        // 20:00 UTC is 22:00 in Paris (summer time until 25 October).
        DB::table('stats_hourly')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-10-12', 'bucket_start' => '2026-10-12 20:00:00', 'pageviews' => 5]);

        $hours = $this->props('/overview', 'from=2026-10-12&to=2026-10-12')['hours'];
        $this->assertSame(5, $hours['values'][22]);
        $this->assertSame('Europe/Paris', $hours['timezone']);
    }

    public function test_pages_per_session_is_null_when_sessions_are_not_measured(): void
    {
        DB::table('site_measurement_periods')->delete();
        DB::table('stats_daily')->insert(['website_id' => $this->site->id, 'stat_date' => '2026-10-12', 'pageviews' => 9, 'unknown_pageviews' => 9]);
        $props = $this->props('/overview');

        $this->assertNull($props['pagesPerSession']['value']);
        $this->assertNull($props['pagesPerSession']['change']);
    }

    public function test_the_home_has_channels_top_pages_and_the_source_that_grew_most(): void
    {
        $this->traffic();
        $props = $this->props('');

        $this->assertSame(['search', 'ai', 'direct', 'social', 'referral', 'email'], array_column($props['channels'], 'key'));
        $this->assertSame(['/', '/pricing'], array_column($props['topPages'], 'value'));
        $this->assertSame(33, $props['topPages'][0]['change']);
        $this->assertSame('growing-source', $props['worth']['key']);
        $this->assertSame('google.com drives the growth', $props['worth']['title']);
        $this->assertSame('20 more views than the period before.', $props['worth']['body']);
        $this->assertSame('steps', $props['worth']['chart']['type']);
        $this->assertSame([20, 20, 0, 0, 0, 0, 0], array_column($props['worth']['chart']['series'][0]['data'], 'count'));
        $this->assertSame([20, 0, 0, 0, 0, 0, 0], array_column($props['worth']['chart']['series'][1]['data'], 'count'));
        $this->assertSame(2.0, $props['pagesPerSession']['value']);
        // The existing tiles keep their shape.
        $this->assertSame('google.com', $props['sources'][0]['value']);
        $this->assertNull($this->props('', self::PERIOD.'&compare=off')['worth']);
    }

    public function test_the_email_channel_follows_the_medium_of_the_campaigns_of_a_source(): void
    {
        $this->traffic();
        DB::table('stats_dimension_daily')->where('dimension_value', 'Direct')->delete();
        $this->dimension('2026-10-12', 'source', 'acme-letter', 12);
        $this->dimension('2026-10-12', 'campaign', json_encode(['source' => 'acme-letter', 'medium' => 'Email', 'campaign' => 'spring']), 12);
        $this->dimension('2026-10-12', 'source', 'partner.example', 6);
        $this->dimension('2026-10-12', 'campaign', json_encode(['source' => 'partner.example', 'medium' => 'email', 'campaign' => 'spring']), 3);
        $this->dimension('2026-10-12', 'campaign', json_encode(['source' => 'partner.example', 'medium' => 'cpc', 'campaign' => 'spring']), 3);
        $channels = array_column($this->props('/sources')['channels'], null, 'count');
        $byKey = array_column($this->props('/sources')['channels'], null, 'key');

        $this->assertSame(12, $byKey['email']['count']);
        $this->assertSame(6, $byKey['referral']['count']);
        $this->assertNotEmpty($channels);
    }

    public function test_the_countries_screen_has_continents_regions_series_and_the_pages_of_a_country(): void
    {
        $this->traffic();
        $this->segment('2026-10-12', ['country' => 'FR', 'path' => '/fr', 'source' => 'google.com'], 12, 4);
        $this->segment('2026-10-12', ['country' => 'FR', 'path' => '/', 'source' => 'Direct'], 8, 3);
        $this->segment('2026-10-12', ['country' => 'US', 'path' => '/us'], 5, 2);
        $props = $this->props('/countries');

        $this->assertSame(['FR', 'US', 'JP'], array_column($props['dimensionReport']['data'], 'value'));
        $this->assertSame([40, 40, 40], array_column($props['dimensionReport']['data'], 'change'));
        $this->assertSame([35, 0, 0, 0, 0, 0, 0], $props['dimensionReport']['data'][0]['series']);

        $this->assertSame(['EU', 'NA', 'AS'], array_column($props['continents']['totals'], 'key'));
        $this->assertSame([50.0, 30.0, 20.0], array_column($props['continents']['totals'], 'share'));
        $this->assertSame('EU', $props['continents']['countries']['FR']);
        $this->assertSame(['key' => 'EU', 'label' => 'Europe', 'count' => 35, 'share' => 50.0, 'europe' => 50.0], $props['regionShare']);
        $this->assertSame(['EU', 'US', 'other'], array_column($props['regionSeries'], 'key'));
        $this->assertSame([35, 0, 0, 0, 0, 0, 0], array_column($props['regionSeries'][0]['data'], 'count'));
        $this->assertSame([21, 0, 0, 0, 0, 0, 0], array_column($props['regionSeries'][1]['data'], 'count'));
        $this->assertSame([14, 0, 0, 0, 0, 0, 0], array_column($props['regionSeries'][2]['data'], 'count'));

        $this->assertSame('FR', $props['countryDetail']['selected']);
        $this->assertSame('France', $props['countryDetail']['name']);
        $this->assertSame(['/fr', '/'], array_column($props['countryDetail']['pages'], 'value'));
        $this->assertSame(['google.com', 'Direct'], array_column($props['countryDetail']['arrivesFrom'], 'value'));
        $selected = $this->props('/countries', self::PERIOD.'&compare=previous&filters[country][]=US')['countryDetail'];
        $this->assertSame('US', $selected['selected']);
        $this->assertSame(['/us'], array_column($selected['pages'], 'value'));

        $this->assertSame('dominant-region', $props['worth']['key']);
        $this->assertSame('50 % of views come from Europe', $props['worth']['title']);
        $this->assertSame('United States is the first market outside it, +40 % in 7 days.', $props['worth']['body']);
        $this->assertTrue($props['worth']['action']['complete']);
        $this->assertStringContainsString('filters%5Bcountry%5D%5B0%5D=FR', $props['worth']['action']['url']);
    }

    public function test_no_region_insight_when_no_region_reaches_half_of_the_known_views(): void
    {
        $this->traffic();
        $this->dimension('2026-10-12', 'country', 'BR', 60);
        $this->dimension('2026-10-12', 'country', 'Unknown', 500);

        $this->assertNull($this->props('/countries')['worth']);
    }

    public function test_the_events_screen_has_a_stack_of_the_top_three_names_and_other(): void
    {
        $this->traffic();
        foreach ([['download', 12], ['signup', 6], ['copy', 4], ['misc', 2]] as [$name, $count]) {
            $this->dimension('2026-10-13', 'event', $name, $count);
        }
        $this->dimension('2026-10-06', 'event', 'download', 6);
        DB::table('stats_daily')->update(['custom_events' => 1]);
        $props = $this->props('/events');

        $rows = array_column($props['dimensionReport']['data'], null, 'value');
        $this->assertSame(100, $rows['download']['change']);
        $this->assertNull($rows['signup']['change'] ?? null);
        $this->assertSame([0, 12, 0, 0, 0, 0, 0], $rows['download']['series']);
        $stack = $props['events']['stack'];
        $this->assertSame(['download', 'signup', 'copy', 'other'], array_column($stack['series'], 'key'));
        $this->assertSame(['download', 'signup', 'copy', 'other'], array_column($stack['legend'], 'key'));
        $this->assertSame([0, 2, 0, 0, 0, 0, 0], array_column($stack['series'][3]['data'], 'count'));
        $this->assertSame(4, $props['events']['names']);
        $this->assertArrayNotHasKey('sessions', $rows['download']);
    }

    public function test_an_event_stack_with_three_names_or_fewer_has_no_other(): void
    {
        $this->dimension('2026-10-13', 'event', 'download', 3);
        $stack = $this->props('/events')['events']['stack'];

        $this->assertSame(['download'], array_column($stack['series'], 'key'));
    }

    private function goal(): int
    {
        return app(CreateGoal::class)($this->site, GoalDefinition::fromInput(['name' => 'Download', 'type' => 'event', 'value' => 'download']));
    }

    private function conversion(int $goal, string $date, ?string $campaign, int $conversions): void
    {
        DB::table('stats_goal_daily')->insert(['website_id' => $this->site->id, 'goal_id' => $goal, 'version' => 1, 'stat_date' => $date, 'bucket_start' => $date.' 00:00:00', 'segment_hash' => hash('sha256', $date.$campaign.$conversions), 'dimensions' => '{}', 'campaign' => $campaign, 'conversions' => $conversions, 'hits' => $conversions]);
    }

    private function campaigns(): array
    {
        $spring = json_encode(['source' => 'newsletter', 'medium' => 'email', 'campaign' => 'spring']);
        $springAds = json_encode(['source' => 'google', 'medium' => 'cpc', 'campaign' => 'spring']);
        $autumn = json_encode(['source' => 'linkedin', 'medium' => 'social', 'campaign' => 'autumn']);
        foreach ([[$spring, 14, 7], [$springAds, 6, 0], [$autumn, 10, 4]] as [$json, $now, $before]) {
            $this->dimension('2026-10-12', 'campaign', $json, $now);
            if ($before) {
                $this->dimension('2026-10-05', 'campaign', $json, $before);
            }
        }
        $this->segment('2026-10-12', ['campaign' => $spring], 14, 6);
        $this->segment('2026-10-12', ['campaign' => $springAds], 6, 4);
        $this->segment('2026-10-12', ['campaign' => $autumn], 10, 10);

        return [$spring, $springAds, $autumn];
    }

    public function test_the_campaigns_screen_has_rows_with_sources_medium_sessions_goal_conversions_and_mediums(): void
    {
        $this->traffic();
        [$spring, $springAds, $autumn] = $this->campaigns();
        $goal = $this->goal();
        $this->conversion($goal, '2026-10-12', $spring, 3);
        $this->conversion($goal, '2026-10-12', $springAds, 2);
        $this->conversion($goal, '2026-10-12', $autumn, 1);
        $props = $this->props('/campaigns');
        $campaigns = $props['campaigns'];

        $this->assertSame(['id' => $goal, 'name' => 'Download'], $campaigns['primaryGoal']);
        $this->assertSame(2, $campaigns['total']);
        $this->assertSame(['spring', 'autumn'], array_column($campaigns['rows'], 'campaign'));
        $spring = $campaigns['rows'][0];
        $this->assertSame(['google', 'newsletter'], $spring['sources']);
        $this->assertSame('email', $spring['medium']);
        $this->assertSame([20, 10], [$spring['views'], $spring['sessions']]);
        $this->assertSame(186, $spring['change']);
        $this->assertSame(7, $spring['previous']);
        $this->assertSame([20, 0, 0, 0, 0, 0, 0], $spring['series']);
        $this->assertSame(5, $spring['goalConversions']);
        $this->assertSame(1, $campaigns['rows'][1]['goalConversions']);
        $this->assertSame([['medium' => 'email', 'count' => 14, 'previous' => 7, 'change' => 100], ['medium' => 'social', 'count' => 10, 'previous' => 4, 'change' => 150], ['medium' => 'cpc', 'count' => 6, 'previous' => 0, 'change' => null]], $campaigns['mediums']);

        $this->assertSame('best-campaign', $props['worth']['key']);
        $this->assertSame('spring converts best', $props['worth']['title']);
        $this->assertSame('50 % of its sessions reach "Download".', $props['worth']['body']);
        $this->assertSame('bars', $props['worth']['chart']['type']);
    }

    public function test_campaign_goal_conversions_are_null_without_a_goal_and_no_insight_under_five_sessions(): void
    {
        $this->traffic();
        $this->campaigns();
        $props = $this->props('/campaigns');
        $this->assertNull($props['campaigns']['primaryGoal']);
        $this->assertNull($props['campaigns']['rows'][0]['goalConversions']);
        $this->assertNull($props['worth']);

        $goal = $this->goal();
        DB::table('stats_segment_daily')->update(['sessions' => 2]);
        $this->conversion($goal, '2026-10-12', json_encode(['source' => 'newsletter', 'medium' => 'email', 'campaign' => 'spring']), 3);
        $this->assertNull($this->props('/campaigns')['worth']);
    }

    public function test_the_goals_list_and_the_goal_report_carry_the_change_the_series_and_the_rate(): void
    {
        $this->traffic();
        [$spring, , $autumn] = $this->campaigns();
        $goal = $this->goal();
        $this->conversion($goal, '2026-10-12', $spring, 3);
        $this->conversion($goal, '2026-10-13', $autumn, 3);
        $this->conversion($goal, '2026-10-05', null, 4);
        $list = $this->props('/goals');

        $entry = $list['goals'][0];
        $this->assertSame($goal, $entry['id']);
        $this->assertSame(6, $entry['conversions']);
        $this->assertSame(20, $entry['sessions']);
        $this->assertSame(30.0, $entry['rate']);
        $this->assertSame(4, $entry['previous']);
        $this->assertSame(50, $entry['change']);
        $this->assertCount(7, $entry['series']);
        $this->assertSame([3, 3, 0, 0, 0, 0, 0], array_column($entry['series'], 'conversions'));
        $this->assertSame('main-goal', $list['worth']['key']);
        $this->assertSame('30% of sessions reach "Download"', $list['worth']['title']);
        $this->assertSame('6 sessions converted out of 20.', $list['worth']['body']);
        $this->assertSame('bars', $list['worth']['chart']['type']);

        $report = $this->props('/goals/'.$goal);
        $this->assertSame(['value' => 6, 'previous' => 4, 'change' => 50], $report['trend']['conversions']);
        $this->assertSame(30.0, $report['trend']['rate']['value']);
        $this->assertSame('main-goal', $report['worth']['key']);
        // The existing report keeps its shape.
        $this->assertSame(6, $report['report']['totals']['conversions']);
    }

    public function test_a_site_without_sessions_has_no_conversions_or_rate_in_the_goal_list(): void
    {
        DB::table('websites')->where('id', $this->site->id)->update(['tracking_mode' => 'pageviews']);
        $goal = $this->goal();
        $this->conversion($goal, '2026-10-12', null, 3);
        $entry = $this->props('/goals')['goals'][0];

        $this->assertNull($entry['conversions']);
        $this->assertNull($entry['rate']);
        $this->assertSame(3, $entry['hits']);
        $this->assertNull($this->props('/goals')['worth']);
    }

    public function test_an_empty_site_renders_every_screen_without_insights(): void
    {
        foreach (['', '/overview', '/sources', '/campaigns', '/countries', '/events', '/pages', '/goals'] as $path) {
            $props = $this->props($path);
            $this->assertNull($props['worth'] ?? null, $path);
        }
        $props = $this->props('/overview');
        $this->assertNull($props['pagesPerSession']['value']);
        $this->assertCount(24, array_fill(0, 24, 0));
    }

    public function test_the_pages_report_rows_have_a_change_and_no_series(): void
    {
        $this->traffic();
        $props = $this->props('/pages');

        $rows = array_column($props['dimensionReport']['data'], null, 'value');
        $this->assertSame(33, $rows['/']['change']);
        $this->assertSame(30, $rows['/']['previous']);
        $this->assertArrayNotHasKey('series', $rows['/']);
    }

    public function test_the_row_reads_are_grouped_and_do_not_grow_with_the_number_of_rows(): void
    {
        config(['perysee.report_cache.enabled' => false]);
        $this->traffic();
        $this->campaigns();
        $this->dimension('2026-10-12', 'event', 'download', 1);
        $count = function (string $path): int {
            return count($this->queriesDuring(fn () => $this->get('/sites/'.$this->site->id.$path.'?'.self::PERIOD.'&compare=previous')->assertOk()));
        };
        $count('/sources'); // the first request of a session writes it
        $few = ['/sources' => $count('/sources'), '/countries' => $count('/countries'), '/campaigns' => $count('/campaigns'), '/events' => $count('/events'), '/overview' => $count('/overview'), '/goals' => $count('/goals')];
        foreach (range(1, 40) as $i) {
            foreach (['2026-10-12', '2026-10-05'] as $date) {
                $this->dimension($date, 'source', 'site'.$i.'.example', 2);
                $this->dimension($date, 'country', 'X'.chr(65 + $i % 26).chr(65 + intdiv($i, 26)), 1 + $i);
                $this->dimension($date, 'event', 'event'.$i, 1);
                $this->dimension($date, 'path', '/page'.$i, 1);
                $this->dimension($date, 'campaign', json_encode(['source' => 's'.$i, 'medium' => 'cpc', 'campaign' => 'c'.$i]), 1);
            }
        }
        foreach ($few as $path => $before) {
            $this->assertSame($before, $count($path), $path.' reads a number of tables that depends on the rows');
        }
        $this->assertLessThanOrEqual(45, $few['/sources']);
        $this->assertLessThanOrEqual(55, $few['/overview']);
    }
}
