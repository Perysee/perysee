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

namespace App\Updates\Dump;

/**
 * One way of writing the whole database to a SQL file.
 */
interface DumpMethod
{
    /** Short identifier used by the command line option: "native" or "php". */
    public function name(): string;

    public function label(): string;

    public function available(): bool;

    /**
     * Writes a complete, restorable SQL dump to $path, ending with {@see CompleteDump::MARKER}.
     *
     * @param  ?list<string>  $tables  the tables to dump; the whole database when null
     */
    public function dump(string $path, ?array $tables = null): void;
}
