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

namespace App\Support\Apcu;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tells whether APCu is shared by the PHP processes that serve the requests. Under PHP-FPM it is; under CGI and
 * some LSAPI setups each process has its own memory, and a rate limit kept there would be counted per process, so
 * far too loose. The probe proves it between two requests served by different processes: the first writes a token
 * to APCu and to the application cache, a later one served by another process reads both. Same token: shared.
 * Token missing from APCu: not shared. The verdict is kept a day in the application cache, then proved again.
 * Until a verdict exists, and on the command line, the answer is "not shared": the limiter stays on the cache.
 */
final class ApcuProbe
{
    public const VERDICT = 'coordination:apcu';

    public const PROBE = 'coordination:apcu-probe';

    public const APCU_KEY = 'perysee:apcu-probe';

    public const VERDICT_SECONDS = 86400;

    public const PROBE_SECONDS = 900;

    public function __construct(private readonly ApcuStore $apcu, private readonly string $sapi = PHP_SAPI) {}

    /** Whether the limiter may count in APCu. One read of the application cache once the verdict is known. */
    public function shared(): bool
    {
        return $this->status() === 'shared';
    }

    /**
     * Where the proof stands: `shared`, `private`, `pending` (waiting for a request served by another process),
     * `unavailable` (no APCu) or `cli` (the command line has its own APCu, never the one of the web server).
     */
    public function status(bool $probe = true): string
    {
        if ($this->sapi === 'cli' || $this->sapi === 'phpdbg') {
            return 'cli';
        }
        if (! $this->apcu->available()) {
            return 'unavailable';
        }
        try {
            $verdict = Cache::get(self::VERDICT);
            if ($verdict === 'shared' || $verdict === 'private') {
                return $verdict;
            }
            if (! $probe) {
                return 'pending';
            }
            $pid = $this->apcu->processId();
            $started = Cache::get(self::PROBE);
            if (! is_array($started) || ! isset($started['pid'], $started['token'])) {
                $token = Str::random(24);
                $this->apcu->store(self::APCU_KEY, $token, self::PROBE_SECONDS);
                Cache::put(self::PROBE, ['pid' => $pid, 'token' => $token], self::PROBE_SECONDS);

                return 'pending';
            }
            if ((int) $started['pid'] === $pid) {
                return 'pending';
            }
            $verdict = $this->apcu->fetch(self::APCU_KEY) === $started['token'] ? 'shared' : 'private';
            Cache::put(self::VERDICT, $verdict, self::VERDICT_SECONDS);
            Cache::forget(self::PROBE);

            return $verdict;
        } catch (Throwable) {
            return 'pending';
        }
    }
}
