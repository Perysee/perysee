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

use App\Updates\UpdatePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class UpdatePolicyTest extends TestCase
{
    use RefreshDatabase;

    private function policy(): UpdatePolicy
    {
        $this->app->forgetInstance(UpdatePolicy::class);

        return $this->app->make(UpdatePolicy::class);
    }

    public function test_patches_are_installed_by_default_at_night(): void
    {
        $policy = $this->policy();

        $this->assertSame('patch', $policy->mode());
        $this->assertSame(3, $policy->hour());
        $this->assertFalse($policy->forced());
    }

    public function test_the_mode_decides_which_versions_may_be_installed_alone(): void
    {
        $policy = $this->policy();
        $this->assertTrue($policy->allows('0.21.0', '0.21.3'));
        $this->assertFalse($policy->allows('0.21.0', '0.22.0'));
        $this->assertFalse($policy->allows('0.21.3', '0.21.3'));
        $this->assertFalse($policy->allows('0.21.3', '0.21.2'));

        $policy->save('minor', 3, []);
        $this->assertTrue($policy->allows('0.21.0', '0.22.0'));
        $this->assertTrue($policy->allows('1.4.0', '1.5.2'));
        $this->assertFalse($policy->allows('1.4.0', '2.0.0'));

        $policy->save('off', 3, []);
        $this->assertFalse($policy->allows('0.21.0', '0.21.1'));
    }

    public function test_a_prerelease_or_an_unreadable_version_is_never_installed_alone(): void
    {
        $policy = $this->policy();
        $policy->save('minor', 3, []);

        $this->assertFalse($policy->allows('0.21.0', '0.22.0-beta.1'));
        $this->assertFalse($policy->allows('0.21.0', 'latest'));
    }

    public function test_updates_run_only_in_their_two_hour_window_of_the_schedule_timezone(): void
    {
        config(['app.schedule_timezone' => 'Europe/Paris']);
        $policy = $this->policy();

        $this->assertTrue($policy->inWindow(Carbon::parse('2026-12-14 03:00', 'Europe/Paris')));
        $this->assertTrue($policy->inWindow(Carbon::parse('2026-12-14 04:59', 'Europe/Paris')));
        $this->assertFalse($policy->inWindow(Carbon::parse('2026-12-14 05:00', 'Europe/Paris')));
        $this->assertTrue($policy->inWindow(Carbon::parse('2026-12-14 02:00', 'UTC')));
        $this->assertFalse($policy->inWindow(Carbon::parse('2026-12-14 04:00', 'UTC')));

        $policy->save('patch', 23, []);
        $this->assertTrue($policy->inWindow(Carbon::parse('2026-12-14 00:30', 'Europe/Paris')));
    }

    public function test_the_environment_imposes_a_mode_that_the_page_cannot_change(): void
    {
        config(['perysee.update.auto' => 'off']);
        $policy = $this->policy();
        $policy->save('minor', 4, []);

        $this->assertSame('off', $policy->mode());
        $this->assertTrue($policy->forced());
        $this->assertSame(4, $policy->hour());
    }

    public function test_a_version_tried_once_is_never_tried_again_alone(): void
    {
        $policy = $this->policy();
        $this->assertFalse($policy->attempted('core', '0.21.1'));

        $policy->remember('core', '0.21.1');

        $this->assertTrue($this->policy()->attempted('core', 'v0.21.1'));
        $this->assertFalse($this->policy()->attempted('core', '0.21.2'));
        $this->assertFalse($this->policy()->attempted('module:assistant', '0.21.1'));
    }

    public function test_only_usable_channels_with_a_target_are_kept(): void
    {
        $policy = $this->policy();
        $policy->save('patch', 3, [['key' => 'core.mail', 'target' => ' ops@example.org '], ['key' => 'core.mail', 'target' => ''], ['key' => 'bad key', 'target' => 'x']]);

        $this->assertSame([['key' => 'core.mail', 'target' => 'ops@example.org']], $this->policy()->channels());
    }
}
