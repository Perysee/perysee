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

use App\Analytics\Tracking\UpdateTrackingOptions;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/** A module turns the automatic tracking on the same way the settings page does: logged in the continuity log. */
class UpdateTrackingOptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_turns_options_on_and_logs_each_change_once(): void
    {
        $site = Website::factory()->create(['track_outbound' => false, 'track_downloads' => false, 'track_404' => false]);

        $options = app(UpdateTrackingOptions::class)($site, ['outbound' => true, 'not_found' => true], User::factory()->create()->id);

        $this->assertSame(['outbound' => true, 'downloads' => false, 'not_found' => true], $options);
        $this->assertTrue($site->fresh()->track_outbound);
        $this->assertTrue($site->track_404, 'the given model follows');
        $this->assertEqualsCanonicalizing(['auto_outbound', 'auto_not_found'], DB::table('continuity_log')->where('website_id', $site->id)->pluck('kind')->all());

        app(UpdateTrackingOptions::class)($site, ['outbound' => true]);
        $this->assertSame(2, DB::table('continuity_log')->where('website_id', $site->id)->count(), 'no change, no entry');
    }

    public function test_unknown_options_and_non_boolean_values_are_refused(): void
    {
        $site = Website::factory()->create();

        foreach ([['tracking_mode' => true], ['outbound' => 'yes']] as $options) {
            try {
                app(UpdateTrackingOptions::class)($site, $options);
                $this->fail('accepted '.json_encode($options));
            } catch (InvalidArgumentException) {
                $this->assertFalse($site->fresh()->track_outbound);
            }
        }
    }
}
