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

namespace App\Backups;

use Generator;
use RuntimeException;

/**
 * Splits a SQL dump (mariadb-dump or the PHP dump) into the statements to send one by one, so that a restore needs
 * no client tool on the server. Read line by line: memory follows the longest statement, not the size of the dump.
 */
final class SqlStatements
{
    /**
     * @param  resource  $stream
     * @return Generator<int, string>
     */
    public static function read($stream): Generator
    {
        $statement = '';
        $delimiter = ';';
        // The quote or "*/" the scan is inside of, and whether the open comment is one the server executes.
        $inside = null;
        $keepComment = false;
        while (($line = fgets($stream)) !== false) {
            if ($inside === null && trim($statement) === '' && preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $match) === 1) {
                $delimiter = $match[1];

                continue;
            }
            $length = strlen($line);
            $stops = "'\"`-#/".$delimiter[0];
            $position = 0;
            while ($position < $length) {
                if ($inside === '*/') {
                    $end = strpos($line, '*/', $position);
                    $next = $end === false ? $length : $end + 2;
                    if ($keepComment) {
                        $statement .= substr($line, $position, $next - $position);
                    }
                    $inside = $end === false ? '*/' : null;
                    $position = $next;

                    continue;
                }
                if ($inside !== null) {
                    $plain = strcspn($line, $inside === '`' ? '`' : $inside.'\\', $position);
                    // The closing quote, or a backslash and the character it escapes.
                    $taken = $plain + (($line[$position + $plain] ?? '') === '\\' ? 2 : 1);
                    $statement .= substr($line, $position, $taken);
                    if (($line[$position + $plain] ?? '') === $inside) {
                        $inside = null;
                    }
                    $position += $taken;

                    continue;
                }
                $plain = strcspn($line, $stops, $position);
                $statement .= substr($line, $position, $plain);
                $position += $plain;
                if ($position >= $length) {
                    break;
                }
                $character = $line[$position];
                if (substr_compare($line, $delimiter, $position, strlen($delimiter)) === 0) {
                    if (trim($statement) !== '') {
                        yield trim($statement);
                    }
                    $statement = '';
                    $position += strlen($delimiter);
                } elseif ($character === "'" || $character === '"' || $character === '`') {
                    $inside = $character;
                    $statement .= $character;
                    $position++;
                } elseif ($character === '#' || preg_match('/\G--(\s|$)/', $line, $match, 0, $position) === 1) {
                    $statement .= "\n";
                    break;
                } elseif (preg_match('/\G\/\*(M?!999999)?/', $line, $match, 0, $position) === 1) {
                    // "/*!" and "/*M!" are run by the server; the sandbox line of mariadb-dump (999999) never is.
                    $keepComment = ! isset($match[1]) && preg_match('/\G\/\*M?!/', $line, $unused, 0, $position) === 1;
                    $statement .= $keepComment ? '/*' : ' ';
                    $inside = '*/';
                    $position += 2;
                } else {
                    $statement .= $character;
                    $position++;
                }
            }
        }
        if ($inside !== null || trim($statement) !== '') {
            throw new RuntimeException('The SQL dump ends in the middle of a statement.');
        }
    }
}
