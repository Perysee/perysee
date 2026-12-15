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

namespace App\Goals;

use App\Modules\ModuleApi;

/**
 * Compares a normalised page path with the value of a path goal. The one place where this comparison lives: the
 * aggregator, the backfill and the preview all call it, so a pattern counts the same everywhere.
 *
 * - exact: the path equals the value (the default, and the only mode before 0.13.0);
 * - prefix: the path starts with the value, as a string ("/blog" also covers "/blogroll");
 * - wildcard: each "*" is a whole segment and stands for one segment or more ("/thanks/*" covers "/thanks/a" and
 *   "/thanks/a/b", not "/thanks/"). There is no free regular expression: slower, risky and hard to explain.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final class PathMatcher
{
    public const MODES = ['exact', 'prefix', 'wildcard'];

    /** @var array<string, string> Compiled wildcard patterns, bounded below. */
    private static array $compiled = [];

    public static function matches(string $mode, string $pattern, string $path): bool
    {
        return match ($mode) {
            'exact' => $path === $pattern,
            'prefix' => str_starts_with($path, $pattern),
            'wildcard' => preg_match(self::regex($pattern), $path) === 1,
            default => false,
        };
    }

    /**
     * Whether the value can be used with this mode: a wildcard pattern has at least one "*" and only as whole segments.
     */
    public static function validPattern(string $mode, string $pattern): bool
    {
        if ($mode !== 'wildcard') {
            return in_array($mode, self::MODES, true);
        }
        $segments = explode('/', $pattern);

        return in_array('*', $segments, true) && ! array_filter($segments, fn (string $segment): bool => $segment !== '*' && str_contains($segment, '*'));
    }

    /**
     * A LIKE pattern, escaped with "!" (use it with ESCAPE '!'), that keeps at least every path the mode accepts; null
     * for exact, which compares with "=". MariaDB compares without case or accents, so the rows it returns must still go
     * through matches().
     */
    public static function like(string $mode, string $pattern): ?string
    {
        $escape = fn (string $text): string => str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text);

        return match ($mode) {
            'prefix' => $escape($pattern).'%',
            'wildcard' => implode('%', array_map($escape, explode('*', $pattern))),
            default => null,
        };
    }

    private static function regex(string $pattern): string
    {
        if (! isset(self::$compiled[$pattern])) {
            if (count(self::$compiled) >= 256) {
                self::$compiled = [];
            }
            // One segment or more; a trailing slash after the last one is allowed.
            $parts = array_map(fn (string $part): string => preg_quote($part, '#'), explode('*', $pattern));
            self::$compiled[$pattern] = '#\A'.implode('[^/]+(?:/[^/]*)*', $parts).'\z#';
        }

        return self::$compiled[$pattern];
    }
}
