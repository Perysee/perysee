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

declare(strict_types=1);

namespace App\Scheduling;

use App\Support\FrameworkCaches;
use App\Updates\UpdateStatus;
use Cron\CronExpression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Runs the due {@see CoreTasks} one after the other, inside the process of `schedule:run` (ADR 013): one PHP process a
 * minute instead of one per command, which matters on shared hosting where the processes of an account are counted.
 *
 * - A task is due when the last occurrence of its cron expression, in the schedule timezone, is later than the last
 *   occurrence it handled. A cron that only runs every five minutes therefore still runs the hourly tasks, late.
 * - Without history (first tick, cache cleared), past occurrences are recorded as handled and only an occurrence on
 *   the current minute runs: no burst of every task after an update or a `cache:clear`.
 * - An occurrence is recorded once its task ran, whether it succeeded or failed: a failing task is reported and waits
 *   for its next occurrence, it is not retried every minute.
 * - A task not started within the time budget stays due and starts at the next tick.
 * - The whole tick holds one cache lock; a second tick meanwhile does nothing.
 * - Framework caches a web installation could not build (ADR 014) are built here, in the command-line PHP.
 * - The requested update never runs in this process: it replaces the code. It runs last, in its own process.
 */
class Tick
{
    /** No task starts once this many seconds have passed since the start of the tick. */
    public const BUDGET_SECONDS = 45;

    /**
     * Lifetime of the tick lock. Only reached when a process dies without releasing it: then the next ticks wait at
     * most this long, less than the ten minutes after which the health page reports a silent scheduler.
     */
    public const LOCK_SECONDS = 300;

    /** The former `withoutOverlapping(120)` of the requested update. */
    public const UPDATE_LOCK_SECONDS = 7200;

    private const LOCK = 'perysee:tick';

    private const UPDATE_LOCK = 'perysee:tick:update';

    /** Name of each task => timestamp of the last occurrence handled; "~name" while an attempt is running. */
    private const STATE = 'perysee:tick:handled';

    public function __construct(
        private readonly CoreTasks $tasks,
        private readonly UpdateStatus $updates,
        private readonly UpdateProcess $process,
        private readonly FrameworkCaches $caches,
    ) {}

    /** @param  list<Task>|null  $tasks  The Core tasks by default. */
    public function run(?array $tasks = null): TickReport
    {
        $report = new TickReport;
        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);
        if (! $lock->get()) {
            $report->locked = true;

            return $report;
        }
        $started = hrtime(true);
        try {
            $this->pass($tasks ?? $this->tasks->all(), $report);
        } finally {
            $lock->release();
            $report->seconds = (hrtime(true) - $started) / 1e9;
        }

        return $report;
    }

    /** @param  list<Task>  $tasks */
    private function pass(array $tasks, TickReport $report): void
    {
        $now = Carbon::now();
        $minute = $now->copy()->startOfMinute()->getTimestamp();
        $timezone = config('app.schedule_timezone', config('app.timezone'));
        $stored = Cache::get(self::STATE);
        $handled = is_array($stored) ? $stored : [];
        $recorded = false;
        $updates = [];
        // A task whose last attempt never ended (killed by the host, out of memory) runs after the others, so that
        // it cannot keep them from running.
        usort($tasks, fn (Task $a, Task $b): int => isset($handled['~'.$a->name]) <=> isset($handled['~'.$b->name]));
        foreach ($tasks as $task) {
            if ($task->replacesCode) {
                $updates[] = $task;

                continue;
            }
            $occurrence = (new CronExpression($task->expression))->getPreviousRunDate($now->copy()->setTimezone($timezone), 0, true, $timezone)->getTimestamp();
            $last = $handled[$task->name] ?? null;
            if (! is_int($last) && $occurrence < $minute) {
                $handled[$task->name] = $occurrence;
                $recorded = true;
                $report->add($task, TickReport::RECORDED);

                continue;
            }
            if (is_int($last) && $occurrence <= $last) {
                $report->add($task, TickReport::NOT_DUE);

                continue;
            }
            if (Carbon::now()->getTimestamp() - $now->getTimestamp() >= self::BUDGET_SECONDS) {
                $report->add($task, TickReport::DEFERRED);

                continue;
            }
            $handled['~'.$task->name] = true;
            Cache::forever(self::STATE, $handled);
            $report->add($task, ...$this->execute($task));
            unset($handled['~'.$task->name]);
            $handled[$task->name] = $occurrence;
            Cache::forever(self::STATE, $handled);
            $recorded = false;
        }
        if ($recorded) {
            Cache::forever(self::STATE, $handled);
        }
        try {
            $this->caches->warmIfPending();
        } catch (Throwable $exception) {
            report($exception);
        }
        foreach ($updates as $task) {
            if ($this->update($task, $report)) {
                $report->stopped = true;

                return;
            }
        }
    }

    /** @return array{0: string, 1: float} */
    private function execute(Task $task): array
    {
        $started = hrtime(true);
        try {
            $code = Artisan::call($task->command);
            if ($code !== 0) {
                report(TaskFailed::exitCode($task, $code, Artisan::output()));
            }
            $status = $code === 0 ? TickReport::RAN : TickReport::FAILED;
        } catch (Throwable $exception) {
            report($exception);
            $status = TickReport::FAILED;
        }

        return [$status, (hrtime(true) - $started) / 1e9];
    }

    /**
     * Same test as `perysee:update --requested`, which stays the authority: an update is requested from the health
     * page, and a Docker instance updates through its image. Only then does a process start.
     *
     * @return bool whether the update ran, and the tick must stop
     */
    private function update(Task $task, TickReport $report): bool
    {
        if ($this->updates->managedByImage() || $this->updates->requested() === null) {
            $report->add($task, TickReport::NOT_DUE);

            return false;
        }
        $lock = Cache::lock(self::UPDATE_LOCK, self::UPDATE_LOCK_SECONDS);
        if (! $lock->get()) {
            $report->add($task, TickReport::OVERLAPPING);

            return false;
        }
        $started = hrtime(true);
        try {
            [$code, $errors] = $this->process->run($task->command);
            if ($code !== 0) {
                report(TaskFailed::exitCode($task, $code, $errors));
            }
            $status = $code === 0 ? TickReport::RAN : TickReport::FAILED;
        } catch (Throwable $exception) {
            report($exception);
            $status = TickReport::FAILED;
        } finally {
            $lock->release();
        }
        $report->add($task, $status, (hrtime(true) - $started) / 1e9);

        return true;
    }
}
