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

namespace App\Support;

/**
 * The names of the variables of the real environment of this process (Docker's `environment:`, a variable exported in
 * a shell or a crontab, an `env[...]` of a php-fpm pool), noted by `bootstrap/app.php` before Laravel loads the `.env`
 * file. Once that file is loaded, `getenv()` and `$_ENV` no longer tell the two apart: Laravel writes the file's
 * values there too.
 *
 * `getenv()` without argument lists the environment of the process, which is also what a child process inherits:
 * the CLI's own, mod_php's (the Apache process, which keeps the container's environment in the Docker image), and
 * under php-fpm the pool's (empty with the default `clear_env = yes`, apart from its `env[...]` lines). Values passed
 * per request (FastCGI parameters, Apache `SetEnv`) are in `$_SERVER` only and are not listed: a child does not
 * inherit them either.
 */
final class ProcessEnvironment
{
    /** @var array<string, true>|null */
    private static ?array $names = null;

    /** Notes the names once per process: a later call (another application in the same process) keeps the first. */
    public static function capture(): void
    {
        self::$names ??= array_fill_keys(array_map('strval', array_keys(getenv())), true);
    }

    public static function has(string $name): bool
    {
        return isset(self::$names[$name]);
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::$names ?? []);
    }

    /**
     * Replaces the noted names. For tests only.
     *
     * @param  list<string>  $names
     */
    public static function remember(array $names): void
    {
        self::$names = array_fill_keys($names, true);
    }
}
