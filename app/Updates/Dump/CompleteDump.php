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

/** Both dump methods end with the same comment: a dump without it was cut short. */
final class CompleteDump
{
    public const MARKER = '-- Dump completed';

    /** Reads a plain or gzip dump to its end. */
    public static function ends(string $path): bool
    {
        $stream = @gzopen($path, 'rb');
        if ($stream === false) {
            return false;
        }
        $last = '';
        while (($line = gzgets($stream)) !== false) {
            if (trim($line) !== '') {
                $last = $line;
            }
        }
        gzclose($stream);

        return str_starts_with($last, self::MARKER);
    }
}
