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

use App\Analytics\Reporting\JourneyReports;
use App\Funnels\FunnelDefinition;
use App\Installation\InstallationState;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FunnelStepPatternTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function errorsOf(array $input): array
    {
        try {
            FunnelDefinition::fromInput($input);
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        return [];
    }

    public function test_a_path_step_keeps_its_match_and_an_exact_step_is_stored_as_before(): void
    {
        $definition = FunnelDefinition::fromInput(['name' => 'Shop', 'steps' => [
            ['type' => 'path', 'value' => '/products/*', 'match' => 'wildcard'],
            ['type' => 'path', 'value' => '/cart', 'match' => 'exact'],
            ['type' => 'path', 'value' => '/thanks', 'match' => 'prefix'],
            ['type' => 'event', 'value' => 'purchase'],
        ]]);

        $this->assertSame([
            ['type' => 'path', 'value' => '/products/*', 'match' => 'wildcard'],
            ['type' => 'path', 'value' => '/cart'],
            ['type' => 'path', 'value' => '/thanks', 'match' => 'prefix'],
            ['type' => 'event', 'value' => 'purchase'],
        ], json_decode($definition->stepsJson(), true));
    }

    public function test_a_step_pattern_is_checked_with_the_messages_of_the_goals(): void
    {
        $this->assertSame(['steps.1.match' => ['Only a page path can be compared by prefix or pattern.']], $this->errorsOf(['name' => 'Shop', 'steps' => [
            ['type' => 'path', 'value' => '/'],
            ['type' => 'event', 'value' => 'purchase', 'match' => 'prefix'],
        ]]));
        $this->assertSame(['steps.0.value' => ['In a pattern, * stands for whole segments: write /thanks/* rather than /thanks*.']], $this->errorsOf(['name' => 'Shop', 'steps' => [
            ['type' => 'path', 'value' => '/products*', 'match' => 'wildcard'],
            ['type' => 'event', 'value' => 'purchase'],
        ]]));
        $this->assertArrayHasKey('steps.0.match', $this->errorsOf(['name' => 'Shop', 'steps' => [
            ['type' => 'path', 'value' => '/', 'match' => 'regex'],
            ['type' => 'event', 'value' => 'purchase'],
        ]]));
    }

    public function test_the_funnel_report_follows_the_pattern_of_each_step(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 10, 26)->setTime(12, 0));
        $site = Website::factory()->create(['tracking_mode' => 'sessions']);
        $sessions = [
            // Through a product page, then a thank-you page under /thanks: converts.
            'a' => [['10:00', '/products/shoes'], ['10:02', '/thanks/order-1']],
            // A product page two segments deep still matches the wildcard.
            'b' => [['10:00', '/products/shoes/red'], ['10:03', '/thanks']],
            // The products index is not a product page: never enters.
            'c' => [['10:00', '/products'], ['10:01', '/thanks']],
            // Enters, never reaches the thank-you page.
            'd' => [['10:00', '/products/hats'], ['10:01', '/about']],
        ];
        foreach ($sessions as $key => $views) {
            foreach ($views as [$time, $path]) {
                DB::table('events')->insert(['website_id' => $site->id, 'received_at' => '2026-10-24 '.$time.':00', 'path' => $path, 'event_type' => 1, 'session_key' => 'session-'.$key, 'consent_given' => true]);
            }
        }
        $steps = json_decode(FunnelDefinition::fromInput(['name' => 'Shop', 'steps' => [
            ['type' => 'path', 'value' => '/products/*', 'match' => 'wildcard'],
            ['type' => 'path', 'value' => '/thanks', 'match' => 'prefix'],
        ]])->stepsJson(), true);

        $service = app(JourneyReports::class);
        $job = $service->request($site, ['kind' => 'funnel', 'steps' => $steps, 'from' => '2026-10-24 00:00:00', 'to' => '2026-10-25 00:00:00', 'filters' => []]);
        for ($i = 0; $i < 20 && $service->tick(10); $i++) {
        }
        $status = $service->publicStatus(DB::table('journey_reports')->find($job->id));

        $this->assertSame('ready', $status['status']);
        $this->assertSame(3, $status['data']['entries']);
        $this->assertSame(2, $status['data']['conversions']);
        // A wildcard reads as itself; a prefix would read as an exact path without its words.
        $this->assertSame(['/products/*', 'Starts with /thanks'], array_column($status['data']['steps'], 'label'));
    }

    public function test_an_exact_step_counts_as_before(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 10, 26)->setTime(12, 0));
        $site = Website::factory()->create(['tracking_mode' => 'sessions']);
        foreach ([['a', '/products'], ['a', '/thanks'], ['b', '/products/shoes'], ['b', '/thanks']] as $i => [$key, $path]) {
            DB::table('events')->insert(['website_id' => $site->id, 'received_at' => '2026-10-24 10:0'.$i.':00', 'path' => $path, 'event_type' => 1, 'session_key' => 'session-'.$key, 'consent_given' => true]);
        }
        $service = app(JourneyReports::class);
        $job = $service->request($site, ['kind' => 'funnel', 'steps' => [['type' => 'path', 'value' => '/products'], ['type' => 'path', 'value' => '/thanks']], 'from' => '2026-10-24 00:00:00', 'to' => '2026-10-25 00:00:00', 'filters' => []]);
        for ($i = 0; $i < 20 && $service->tick(10); $i++) {
        }
        $status = $service->publicStatus(DB::table('journey_reports')->find($job->id));

        $this->assertSame(1, $status['data']['entries']);
        $this->assertSame(1, $status['data']['conversions']);
    }

    public function test_the_api_describes_the_match_of_each_step(): void
    {
        $site = Website::factory()->create(['tracking_mode' => 'sessions']);
        $owner = User::factory()->create();
        $site->members()->attach($owner, ['role' => 'owner']);
        $this->actingAs($owner)->post('/sites/'.$site->id.'/funnels', ['name' => 'Shop', 'steps' => [
            ['type' => 'path', 'value' => '/products/*', 'match' => 'wildcard'],
            ['type' => 'event', 'value' => 'purchase'],
        ]])->assertRedirect();
        [, $secret] = ApiToken::issue($site, $owner, 'Reports', ['funnels'], 60, null);

        $steps = $this->withToken($secret)->getJson('/api/v1/funnels')->assertOk()->json('data.0.steps');

        $this->assertSame([
            ['type' => 'path', 'value' => '/products/*', 'match' => 'wildcard', 'label' => null],
            ['type' => 'event', 'value' => 'purchase', 'match' => 'exact', 'label' => null],
        ], $steps);
    }
}
