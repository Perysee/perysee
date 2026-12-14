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

use App\Analytics\InstanceHealth;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SchedulerEntryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_schedule_holds_a_single_core_entry_that_runs_in_process(): void
    {
        $events = app(Schedule::class)->events();
        $tick = array_values(array_filter($events, fn (Event $event): bool => $event->description === 'perysee:tick'));

        $this->assertCount(1, $tick);
        $this->assertInstanceOf(CallbackEvent::class, $tick[0]);
        $this->assertSame('* * * * *', $tick[0]->expression);
        $this->assertSame([], array_filter($events, fn (Event $event): bool => str_contains((string) $event->command, 'perysee:')), 'No Core command starts its own process any more.');
    }

    public function test_module_tasks_still_go_through_the_laravel_schedule(): void
    {
        // What ModuleProvider::schedule() does once the schedule is resolved.
        app(Schedule::class)->call(fn () => null)->hourly()->description('module task');

        $descriptions = array_map(fn (Event $event): ?string => $event->description, app(Schedule::class)->events());

        $this->assertContains('perysee:tick', $descriptions);
        $this->assertContains('module task', $descriptions);
    }

    public function test_schedule_run_runs_the_tick_which_records_the_heartbeat(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:05:00', 'UTC'));

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertSame('2026-12-09T10:05:00+00:00', app(InstanceHealth::class)->get('heartbeat'));
    }

    public function test_the_tick_command_lists_what_it_ran_and_skipped(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:05:00', 'UTC'));

        $this->artisan('perysee:tick')
            ->expectsOutputToContain('ran       aggregate')
            ->expectsOutputToContain('recorded  update-check')
            ->doesntExpectOutputToContain('not due')
            ->assertSuccessful();
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:05:30', 'UTC'));
        $this->artisan('perysee:tick', ['-v' => true])
            ->expectsOutputToContain('not due   aggregate')
            ->assertSuccessful();
    }
}
