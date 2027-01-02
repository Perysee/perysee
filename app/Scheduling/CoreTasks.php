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

/**
 * The scheduled work of the Core, run by {@see Tick} inside the single process of `schedule:run` (ADR 013). Laravel's
 * schedule only holds one Core entry, `perysee:tick`, besides the tasks that modules register themselves.
 *
 * The order is the order of execution within a tick. Hourly tasks each get their own minute, none a multiple of five,
 * so that they never pile up on the five-minute tasks nor on each other; with a cron that only runs every five minutes,
 * the catch-up of {@see Tick} still runs them, a few minutes late.
 */
final class CoreTasks
{
    /** @return list<Task> */
    public function all(): array
    {
        return [
            // Aggregation and maintenance exclude each other with a MariaDB named lock, independent of the cache.
            new Task('aggregate', 'perysee:aggregate --batch=500 --budget-seconds=15', '*/5 * * * *'),
            // Exit pages and engaged sessions of the sessions idle for 30 minutes; idle, one indexed read.
            new Task('close-sessions', 'perysee:close-sessions --limit=500', '*/5 * * * *'),
            // Also records the heartbeat of the scheduler, read by the health page and SchedulerCheck.
            new Task('maintenance', 'perysee:maintenance --limit=1000', '*/5 * * * *'),
            new Task('rebuild-segments', 'perysee:rebuild-segments --batch=500', '*/5 * * * *'),
            // Without pending work, a single read.
            new Task('rebuild-goals', 'perysee:rebuild-goals --batch=500', '* * * * *'),
            new Task('journey-reports', 'perysee:journey-reports --batch=500 --budget=10', '* * * * *'),
            // Outgoing e-mails (ADR 016): without a queued message, a cache read and no query.
            new Task('mail-queue', 'perysee:mail-queue --limit=20', '* * * * *'),

            new Task('update-check', 'perysee:update:check --quiet-unless-new', '17 4 * * *'),
            new Task('modules-catalog', 'perysee:modules catalog --refresh-only', '43 4 * * *'),
            // Automatic updates (UpdatePolicy), four times an hour: outside the update window, two reads.
            new Task('update-auto', 'perysee:update:auto', '6,24,36,54 * * * *'),
            // The license is confirmed daily, at a time drawn from the instance (not everyone at once); nothing is sent
            // before an activation. The hour and minute come from the application key: stable for one instance, spread
            // across instances.
            new Task('license-refresh', 'perysee:license refresh --quiet-if-none', $this->licenseSlot()),

            // two-factor: retention of the access log (90 days) and of the open-sessions list
            new Task('prune-access-log', 'perysee:prune-access-log --limit=1000', '3 * * * *'),
            // read-api: expired or revoked API tokens, kept out of the idle maintenance pass on purpose
            new Task('prune-api-tokens', 'perysee:prune-api-tokens', '9 * * * *'),
            // Installation check: collector diagnostics expire after seven days.
            new Task('prune-diagnostics', 'perysee:prune-diagnostics', '14 * * * *'),
            // Storage: one size snapshot per table and day (400 days kept); once recorded, an hourly pass costs one read.
            new Task('storage-snapshot', 'perysee:storage-snapshot', '21 * * * *'),
            // Event values and properties: retention of the order identifiers and of the property statistics (ADR 008).
            // Also destroys the visitor salts and fingerprints of the days that are over (ADR 022).
            new Task('prune-event-values', 'perysee:prune-event-values --limit=1000', '27 * * * *'),
            // Continuity log: 1095 days and 500 entries per site (ADR 009), kept out of the idle maintenance pass on purpose.
            new Task('prune-continuity-log', 'perysee:prune-continuity-log --limit=1000', '33 * * * *'),
            // Retention beyond the statistics (ADR 010): session registries, ended share links and expired file-cache
            // entries, each in its own hourly command so that the idle maintenance pass costs no query more.
            new Task('prune-sessions', 'perysee:prune-sessions --limit=1000', '38 * * * *'),
            new Task('prune-share-links', 'perysee:prune-share-links --limit=1000', '44 * * * *'),
            new Task('prune-cache', 'perysee:prune-cache --limit=1000', '49 * * * *'),
            // Storage budget (ADR 011): one read when no budget is set; otherwise one measurement and, at most, a tier change.
            new Task('storage-budget', 'perysee:storage-budget', '56 * * * *'),
            // Outgoing e-mails: sent ones after 7 days, failed ones after 30; also wakes a queue whose marker was lost.
            new Task('prune-outbox', 'perysee:prune-outbox --limit=1000', '52 * * * *'),

            // Takes the update requested from the health page. It replaces the code: run last, in its own process.
            new Task('update-requested', 'perysee:update --requested --yes', '* * * * *', replacesCode: true),
        ];
    }

    /** The first task whose command line starts with $command, for tests and diagnostics. */
    public function find(string $command): ?Task
    {
        foreach ($this->all() as $task) {
            if (str_starts_with($task->command, $command)) {
                return $task;
            }
        }

        return null;
    }

    /** Between 01:00 and 05:59, as the former `dailyAt()` computed it. */
    private function licenseSlot(): string
    {
        $slot = crc32((string) config('app.key'));

        return sprintf('%d %d * * *', $slot % 60, 1 + intdiv($slot % 300, 60));
    }
}
