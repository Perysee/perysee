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

use App\Scheduling\CoreTasks;
use App\Scheduling\Task;
use Tests\TestCase;

class SchedulerCoreTasksTest extends TestCase
{
    public function test_the_registry_keeps_every_command_and_option_of_the_former_schedule(): void
    {
        $commands = array_map(fn (Task $task): string => $task->command, app(CoreTasks::class)->all());

        $this->assertEqualsCanonicalizing([
            'perysee:aggregate --batch=500 --budget-seconds=15',
            'perysee:close-sessions --limit=500',
            'perysee:maintenance --limit=1000',
            'perysee:rebuild-segments --batch=500',
            'perysee:rebuild-goals --batch=500',
            'perysee:journey-reports --batch=500 --budget=10',
            'perysee:update --requested --yes',
            'perysee:update:check --quiet-unless-new',
            'perysee:modules catalog --refresh-only',
            'perysee:update:auto',
            'perysee:license refresh --quiet-if-none',
            'perysee:prune-access-log --limit=1000',
            'perysee:prune-api-tokens',
            'perysee:prune-diagnostics',
            'perysee:storage-snapshot',
            'perysee:prune-event-values --limit=1000',
            'perysee:prune-continuity-log --limit=1000',
            'perysee:prune-sessions --limit=1000',
            'perysee:prune-share-links --limit=1000',
            'perysee:prune-cache --limit=1000',
            'perysee:storage-budget',
            'perysee:mail-queue --limit=20',
            'perysee:prune-outbox --limit=1000',
        ], $commands);
        $this->assertCount(count($commands), array_unique(array_map(fn (Task $task): string => $task->name, app(CoreTasks::class)->all())));
    }

    public function test_frequent_tasks_keep_their_frequency_and_order(): void
    {
        $tasks = app(CoreTasks::class)->all();

        $this->assertSame(['aggregate', 'close-sessions', 'maintenance', 'rebuild-segments', 'rebuild-goals', 'journey-reports'], array_map(fn (Task $task): string => $task->name, array_slice($tasks, 0, 6)));
        $this->assertSame(['*/5 * * * *', '*/5 * * * *', '*/5 * * * *', '*/5 * * * *', '* * * * *', '* * * * *'], array_map(fn (Task $task): string => $task->expression, array_slice($tasks, 0, 6)));
        $this->assertSame('17 4 * * *', app(CoreTasks::class)->find('perysee:update:check')->expression);
        $this->assertSame('43 4 * * *', app(CoreTasks::class)->find('perysee:modules catalog')->expression);
        $this->assertSame('* * * * *', app(CoreTasks::class)->find('perysee:update --requested')->expression);
        $this->assertTrue(app(CoreTasks::class)->find('perysee:update --requested')->replacesCode);
        $this->assertSame('perysee:update --requested --yes', end($tasks)->command, 'The update runs last.');
    }

    public function test_hourly_tasks_are_spread_over_distinct_minutes_that_are_not_multiples_of_five(): void
    {
        $hourly = array_values(array_filter(app(CoreTasks::class)->all(), fn (Task $task): bool => (bool) preg_match('/^\d+ \* \* \* \*$/', $task->expression)));
        $minutes = array_map(fn (Task $task): int => (int) explode(' ', $task->expression)[0], $hourly);

        $this->assertSame([3, 9, 14, 21, 27, 33, 38, 44, 49, 56, 52], $minutes);
        $this->assertSame('perysee:prune-access-log --limit=1000', $hourly[0]->command);
        $this->assertSame('perysee:storage-budget', $hourly[9]->command);
        $this->assertSame('perysee:prune-outbox --limit=1000', $hourly[10]->command);
        $this->assertCount(count($minutes), array_unique($minutes));
        $this->assertSame([], array_filter($minutes, fn (int $minute): bool => $minute % 5 === 0));
    }

    public function test_the_license_slot_still_comes_from_the_application_key(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        $slot = crc32((string) config('app.key'));

        $this->assertSame(sprintf('%d %d * * *', $slot % 60, 1 + intdiv($slot % 300, 60)), app(CoreTasks::class)->find('perysee:license refresh')->expression);
    }
}
