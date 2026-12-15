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

use RuntimeException;

/** A task of the tick ended with a non-zero exit code; reported, and the tick goes on. */
final class TaskFailed extends RuntimeException
{
    public static function exitCode(Task $task, int $code, string $output): self
    {
        $output = trim($output);

        return new self("Scheduled task {$task->name} ({$task->command}) exited with code {$code}.".($output !== '' ? ' Output: '.mb_substr($output, -1000) : ''));
    }
}
