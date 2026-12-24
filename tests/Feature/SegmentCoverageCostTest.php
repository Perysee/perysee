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
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A filtered screen reads the raw events of each period once to say what it covers, not once per block. */
class SegmentCoverageCostTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_filtered_screen_computes_each_coverage_once(): void
    {
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $site = Website::factory()->create();
        $user = User::factory()->create();
        $site->members()->attach($user, ['role' => 'owner']);
        $this->actingAs($user);

        DB::enableQueryLog();
        $this->get('/sites/'.$site->id.'/overview?period=7d&filters[device][]=mobile')->assertOk();

        $checks = array_filter(DB::getQueryLog(), fn (array $entry): bool => str_contains($entry['query'], 'segment_events') && str_contains($entry['query'], 'not exists'));
        $periods = array_map(fn (array $entry): string => json_encode($entry['bindings']), $checks);
        // The period shown and the one it is compared with.
        $this->assertCount(2, $periods);
        $this->assertSame(array_values(array_unique($periods)), array_values($periods));
    }
}
