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

use App\Scheduling\Task;
use App\Scheduling\TaskFailed;
use App\Scheduling\Tick;
use App\Scheduling\TickReport;
use App\Scheduling\UpdateProcess;
use App\Updates\UpdateStatus;
use ArrayObject;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Tests\TestCase;

class SchedulerTickTest extends TestCase
{
    use RefreshDatabase;

    /** @var ArrayObject<int, string> */
    private ArrayObject $ran;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ran = $ran = new ArrayObject;
        // A closure command is bound to the command object: share the record through the captured variable.
        $this->command('tick-test:record {label}', function (string $label) use ($ran): int {
            $ran[] = $label;

            return 0;
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function command(string $signature, \Closure $callback): void
    {
        $this->app[Kernel::class]->registerCommand(new ClosureCommand($signature, $callback));
    }

    /** @return list<Task> */
    private function tasks(): array
    {
        return [
            new Task('five', 'tick-test:record five', '*/5 * * * *'),
            new Task('minute', 'tick-test:record minute', '* * * * *'),
            new Task('hourly', 'tick-test:record hourly', '3 * * * *'),
        ];
    }

    /** @return list<string> */
    private function tickAt(string $time, ?array $tasks = null): array
    {
        Carbon::setTestNow(Carbon::parse($time, 'UTC'));
        $this->ran->exchangeArray([]);
        app(Tick::class)->run($tasks ?? $this->tasks());

        return $this->ran->getArrayCopy();
    }

    public function test_a_task_killed_before_it_ended_runs_after_the_others_on_the_next_pass(): void
    {
        $this->tickAt('2026-12-09 10:04:10');
        // What a pass killed during "five" leaves behind: the attempt, and no handled occurrence.
        $state = Cache::get('perysee:tick:handled');
        Cache::forever('perysee:tick:handled', $state + ['~five' => true]);

        $this->assertSame(['minute', 'five'], $this->tickAt('2026-12-09 10:05:10'));
        $this->assertArrayNotHasKey('~five', Cache::get('perysee:tick:handled'));
        $this->assertSame(['five', 'minute'], $this->tickAt('2026-12-09 10:10:10'));
    }

    public function test_the_attempt_is_noted_before_the_task_runs(): void
    {
        $seen = null;
        $this->command('tick-test:peek', function () use (&$seen): int {
            $seen = Cache::get('perysee:tick:handled');

            return 0;
        });

        $this->tickAt('2026-12-09 10:04:10', [new Task('peek', 'tick-test:peek', '* * * * *')]);

        $this->assertArrayHasKey('~peek', $seen);
    }

    public function test_the_first_pass_records_past_occurrences_without_running_them(): void
    {
        $this->assertSame(['minute'], $this->tickAt('2026-12-09 10:07:10'));
        $this->assertSame(['minute'], $this->tickAt('2026-12-09 10:08:10'));
    }

    public function test_an_occurrence_on_the_current_minute_runs_on_the_first_pass(): void
    {
        $this->assertSame(['minute', 'hourly'], $this->tickAt('2026-12-09 10:03:00'));
        $this->assertSame(['five', 'minute'], $this->tickAt('2026-12-09 10:05:00'));
    }

    public function test_a_task_runs_once_per_occurrence(): void
    {
        $this->tickAt('2026-12-09 10:04:10');

        $this->assertSame(['five', 'minute'], $this->tickAt('2026-12-09 10:05:02'));
        $this->assertSame([], $this->tickAt('2026-12-09 10:05:40'), 'The occurrence of 10:05 was handled.');
        $this->assertSame(['minute'], $this->tickAt('2026-12-09 10:06:01'));
    }

    public function test_a_cron_every_five_minutes_still_runs_hourly_tasks_spread_on_other_minutes(): void
    {
        $this->tickAt('2026-12-09 10:00:05');

        $this->assertSame(['five', 'minute', 'hourly'], $this->tickAt('2026-12-09 10:05:05'));
        $this->assertSame(['five', 'minute'], $this->tickAt('2026-12-09 10:10:05'));
        $this->assertSame(['five', 'minute'], $this->tickAt('2026-12-09 11:00:05'));
        $this->assertSame(['five', 'minute', 'hourly'], $this->tickAt('2026-12-09 11:05:05'));
    }

    public function test_occurrences_follow_the_schedule_timezone(): void
    {
        config(['app.schedule_timezone' => 'Europe/Paris']);
        $daily = [new Task('daily', 'tick-test:record daily', '17 4 * * *')];
        $this->assertSame([], $this->tickAt('2026-12-09 03:20:00', $daily), '04:17 in Paris is 03:17 UTC: recorded on the first pass.');

        $this->assertSame([], $this->tickAt('2026-12-10 03:16:30', $daily));
        $this->assertSame(['daily'], $this->tickAt('2026-12-10 03:17:30', $daily));
    }

    public function test_a_task_not_started_within_the_budget_runs_at_the_next_tick(): void
    {
        $this->command('tick-test:slow', function (): int {
            Carbon::setTestNow(Carbon::now()->addSeconds(Tick::BUDGET_SECONDS + 5));

            return 0;
        });
        $tasks = [new Task('slow', 'tick-test:slow', '*/5 * * * *'), new Task('late', 'tick-test:record late', '5 * * * *')];
        $this->tickAt('2026-12-09 10:04:00', $tasks);

        Carbon::setTestNow(Carbon::parse('2026-12-09 10:05:00', 'UTC'));
        $report = app(Tick::class)->run($tasks);
        $this->assertSame(['slow'], $report->tasks(TickReport::RAN));
        $this->assertSame(['late'], $report->tasks(TickReport::DEFERRED));
        $this->assertSame([], $this->ran->getArrayCopy());

        $this->assertSame(['late'], $this->tickAt('2026-12-09 10:06:00', $tasks));
    }

    public function test_a_failing_task_is_reported_and_does_not_stop_the_others_nor_run_again_each_minute(): void
    {
        Exceptions::fake();
        $this->command('tick-test:fail', fn (): int => 3);
        $this->command('tick-test:throw', fn () => throw new RuntimeException('Broken task.'));
        $tasks = [new Task('fail', 'tick-test:fail', '*/5 * * * *'), new Task('throw', 'tick-test:throw', '*/5 * * * *'), new Task('after', 'tick-test:record after', '*/5 * * * *')];

        Carbon::setTestNow(Carbon::parse('2026-12-09 10:05:00', 'UTC'));
        $report = app(Tick::class)->run($tasks);

        $this->assertSame(['fail', 'throw'], $report->tasks(TickReport::FAILED));
        $this->assertSame(['after'], $this->ran->getArrayCopy());
        Exceptions::assertReported(fn (TaskFailed $exception): bool => str_contains($exception->getMessage(), 'exited with code 3'));
        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Broken task.');
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:06:00', 'UTC'));
        $this->assertSame([], app(Tick::class)->run($tasks)->tasks(TickReport::FAILED));
    }

    public function test_a_second_tick_while_one_runs_does_nothing(): void
    {
        $inner = null;
        $this->command('tick-test:nested', function () use (&$inner): int {
            $inner = app(Tick::class)->run([new Task('inner', 'tick-test:record inner', '* * * * *')]);

            return 0;
        });

        Carbon::setTestNow(Carbon::parse('2026-12-09 10:05:00', 'UTC'));
        $outer = app(Tick::class)->run([new Task('nested', 'tick-test:nested', '* * * * *')]);

        $this->assertSame(['nested'], $outer->tasks(TickReport::RAN));
        $this->assertTrue($inner->locked);
        $this->assertSame([], $inner->entries);
        $this->assertSame([], $this->ran->getArrayCopy());
        $this->assertTrue(Cache::lock('perysee:tick', 10)->get(), 'The lock is released after the tick.');
    }

    /** @return ArrayObject<int, string> the commands given to the update process */
    private function fakeUpdateProcess(int $exitCode = 0): ArrayObject
    {
        $launched = new ArrayObject;
        $ran = $this->ran;
        $this->app->instance(UpdateProcess::class, new class($launched, $ran, $exitCode) extends UpdateProcess
        {
            public function __construct(private ArrayObject $launched, private ArrayObject $ran, private int $exitCode) {}

            public function run(string $command): array
            {
                $this->launched[] = $command;
                $this->ran[] = 'update process';

                return [$this->exitCode, ''];
            }
        });

        return $launched;
    }

    /** @return list<Task> */
    private function tasksWithUpdate(): array
    {
        return [new Task('minute', 'tick-test:record minute', '* * * * *'), new Task('update-requested', 'perysee:update --requested --yes', '* * * * *', replacesCode: true)];
    }

    public function test_a_requested_update_runs_last_in_its_own_process_then_the_tick_stops(): void
    {
        $launched = $this->fakeUpdateProcess();
        app(UpdateStatus::class)->request('v9.9.9', 'auto', 1);

        $report = app(Tick::class)->run([...$this->tasksWithUpdate(), new Task('never', 'tick-test:record never', '* * * * *', replacesCode: true)]);

        $this->assertSame(['perysee:update --requested --yes'], $launched->getArrayCopy());
        $this->assertSame(['minute', 'update process'], $this->ran->getArrayCopy());
        $this->assertTrue($report->stopped);
        $this->assertSame(['minute', 'update-requested'], $report->tasks(TickReport::RAN));
        $this->assertNotNull(app(UpdateStatus::class)->requested(), 'The process, not the tick, takes the request.');
    }

    public function test_without_a_request_no_process_starts(): void
    {
        $launched = $this->fakeUpdateProcess();

        $report = app(Tick::class)->run($this->tasksWithUpdate());

        $this->assertSame([], $launched->getArrayCopy());
        $this->assertFalse($report->stopped);
        $this->assertSame(['update-requested'], $report->tasks(TickReport::NOT_DUE));
    }

    public function test_a_docker_instance_never_starts_the_update_process(): void
    {
        config(['perysee.install_mode' => 'docker']);
        $launched = $this->fakeUpdateProcess();
        app(UpdateStatus::class)->request('v9.9.9', 'auto', 1);

        app(Tick::class)->run($this->tasksWithUpdate());

        $this->assertSame([], $launched->getArrayCopy());
    }

    public function test_an_update_still_running_is_not_started_twice(): void
    {
        $launched = $this->fakeUpdateProcess();
        app(UpdateStatus::class)->request('v9.9.9', 'auto', 1);
        $this->assertTrue(Cache::lock('perysee:tick:update', Tick::UPDATE_LOCK_SECONDS)->get());

        $report = app(Tick::class)->run($this->tasksWithUpdate());

        $this->assertSame([], $launched->getArrayCopy());
        $this->assertSame(['update-requested'], $report->tasks(TickReport::OVERLAPPING));
    }

    public function test_a_failed_update_process_is_reported(): void
    {
        Exceptions::fake();
        $this->fakeUpdateProcess(1);
        app(UpdateStatus::class)->request('v9.9.9', 'auto', 1);

        $report = app(Tick::class)->run($this->tasksWithUpdate());

        $this->assertSame(['update-requested'], $report->tasks(TickReport::FAILED));
        Exceptions::assertReported(TaskFailed::class);
        $this->assertTrue(Cache::lock('perysee:tick:update', 10)->get(), 'The update lock is released once the process ended.');
    }

    public function test_caches_left_pending_by_the_web_installer_are_built_by_the_next_tick(): void
    {
        mkdir($this->installationDirectory.'/storage/framework', 0755, true);
        $this->app->useStoragePath($this->installationDirectory.'/storage');
        file_put_contents($this->installationDirectory.'/storage/framework/caches-pending.json', json_encode(['attempts' => 1, 'retry_at' => 0]));
        $this->app['env'] = 'production';
        Process::fake();

        app(Tick::class)->run([]);

        Process::assertRan(fn ($process) => in_array('config:cache', $process->command, true));
        $this->assertFileDoesNotExist($this->installationDirectory.'/storage/framework/caches-pending.json');
    }
}
