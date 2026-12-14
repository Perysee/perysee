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

use App\Support\CliPhp;
use Symfony\Component\Process\Process;

/**
 * Runs the requested update in a PHP command-line process of its own and waits for it: the update replaces the code
 * of the application, which the tick's own process must not go on running. {@see CliPhp} picks the command-line
 * binary, never the web server's one.
 */
class UpdateProcess
{
    public function __construct(private readonly CliPhp $php) {}

    /** @return array{0: int, 1: string} the exit code and the error output */
    public function run(string $command): array
    {
        $process = new Process([$this->php->path(), base_path('artisan'), ...explode(' ', $command), '--no-interaction'], base_path(), null, null, null);
        $process->run();

        return [(int) $process->getExitCode(), $process->getErrorOutput()];
    }
}
