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
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The properties and amounts of one event: sales by product, missing pages by address. */
class ApiV1EventPropertiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function row(Website $site, string $date, string $value, int $count, int $amount): void
    {
        DB::table('stats_event_property_daily')->insert(['website_id' => $site->id, 'stat_date' => $date, 'event_name' => 'purchase', 'prop_key' => 'product', 'prop_value' => $value, 'value_hash' => hash('sha256', $value), 'metric_count' => $count, 'value_sum' => $amount, 'valued_count' => $count]);
    }

    public function test_it_gives_the_count_the_amount_the_values_and_the_previous_period(): void
    {
        $this->travelTo('2026-10-25 12:00:00');
        $site = Website::factory()->create(['timezone' => 'UTC', 'currency' => 'EUR']);
        $this->row($site, '2026-10-24', 'Bowl', 3, 90000);
        $this->row($site, '2026-10-24', 'Vase', 1, 45000);
        $this->row($site, '2026-10-17', 'Bowl', 2, 60000);
        [, $secret] = ApiToken::issue($site, null, 't', array_keys(ReportSections::SCOPES), 60, null);

        $data = $this->withToken($secret)->getJson('/api/v1/events/purchase/properties?from=2026-10-19&to=2026-10-25&compare=previous')->assertOk()->json('data');

        $this->assertSame([4, 135, 'EUR'], [$data['count'], (int) $data['value'], $data['currency']]);
        $this->assertSame(['Bowl', 'Vase'], array_column($data['keys'][0]['values'], 'value'));
        $this->assertSame([2, 60], [$data['previous']['count'], (int) $data['previous']['value']]);
    }

    public function test_it_needs_the_events_scope(): void
    {
        $site = Website::factory()->create();
        [, $secret] = ApiToken::issue($site, null, 't', ['overview'], 60, null);

        $this->withToken($secret)->getJson('/api/v1/events/purchase/properties')->assertForbidden();
    }
}
