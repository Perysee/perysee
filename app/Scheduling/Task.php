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
 * One entry of {@see CoreTasks}: an artisan command line, exactly as it would be typed, and the cron expression of
 * its occurrences in the schedule timezone.
 */
final readonly class Task
{
    /**
     * @param  string  $name  Stable identifier: the tick records the last occurrence it handled under this name.
     * @param  bool  $replacesCode  The command replaces the application's code: it never runs inside the tick's process.
     */
    public function __construct(
        public string $name,
        public string $command,
        public string $expression,
        public bool $replacesCode = false,
    ) {}
}
