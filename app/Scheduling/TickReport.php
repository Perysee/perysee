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

/** What one tick did, task by task, for `perysee:tick` and the tests. */
final class TickReport
{
    public const RAN = 'ran';

    public const FAILED = 'failed';

    /** Due, but the time budget of the tick was used up: still due at the next tick. */
    public const DEFERRED = 'deferred';

    public const NOT_DUE = 'not due';

    /** First pass without history: the last occurrence is recorded as done, not run. */
    public const RECORDED = 'recorded';

    /** The update is still running in another process. */
    public const OVERLAPPING = 'overlapping';

    /** @var list<array{task: string, status: string, seconds: float}> */
    public array $entries = [];

    public float $seconds = 0.0;

    /** Another tick holds the lock: nothing was done. */
    public bool $locked = false;

    /** An update ran in its own process: the tick stopped there. */
    public bool $stopped = false;

    public function add(Task $task, string $status, float $seconds = 0.0): void
    {
        $this->entries[] = ['task' => $task->name, 'status' => $status, 'seconds' => $seconds];
    }

    /** @return list<string> */
    public function tasks(string $status): array
    {
        return array_values(array_map(fn (array $entry): string => $entry['task'], array_filter($this->entries, fn (array $entry): bool => $entry['status'] === $status)));
    }
}
