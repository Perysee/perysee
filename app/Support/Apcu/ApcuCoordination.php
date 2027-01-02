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

use App\Support\BatchThrottle;
use App\Support\CacheCoordination;
use App\Support\Coordination;
use App\Support\ReplayClaims;
use Throwable;

/**
 * The collection rate limit and the replay marks in APCu, so that a received batch writes nothing to the disk. Used
 * only when {@see ApcuProbe} proved that APCu is shared by the PHP processes; the failure counters stay in the
 * application cache, since a diagnostic must survive a restart of PHP. A Redis module still takes precedence.
 *
 * The limit is the one of {@see CacheCoordination}: a window starts with the first attempt and lasts `$decaySeconds`,
 * a group is allowed or refused as a whole, and a refused group is not counted.
 */
final class ApcuCoordination implements BatchThrottle, Coordination, ReplayClaims
{
    private const PREFIX = 'perysee:';

    public function __construct(private readonly ApcuStore $apcu, private readonly CacheCoordination $fallback = new CacheCoordination) {}

    public function throttle(string $key, int $maxAttempts, int $decaySeconds): bool
    {
        return $this->throttleMany($key, $maxAttempts, $decaySeconds, 1);
    }

    public function throttleMany(string $key, int $maxAttempts, int $decaySeconds, int $hits): bool
    {
        $hits = max(1, $hits);
        if ($hits > $maxAttempts) {
            return false;
        }
        $counter = self::PREFIX.'rl:'.$key;
        try {
            // The first attempt of a window creates the counter, with the window as its lifetime.
            $this->apcu->add($counter, 0, $decaySeconds);
            $count = $this->apcu->increment($counter, $hits);
            if ($count === false) {
                // The counter expired or was evicted between the two calls: this group opens a new window.
                return $this->apcu->add($counter, $hits, $decaySeconds) || $this->fallback->throttleMany($key, $maxAttempts, $decaySeconds, $hits);
            }
            if ($count > $maxAttempts) {
                // Refused groups are not counted: take this one back.
                $this->apcu->decrement($counter, $hits);

                return false;
            }

            return true;
        } catch (Throwable) {
            return $this->fallback->throttleMany($key, $maxAttempts, $decaySeconds, $hits);
        }
    }

    public function failure(string $name): void
    {
        $this->fallback->failure($name);
    }

    public function failures(string $name): int
    {
        return $this->fallback->failures($name);
    }

    public function stored(int $siteId, string $send): bool
    {
        try {
            return $this->apcu->fetch(self::PREFIX.'batch:'.$siteId.':'.$send) !== false;
        } catch (Throwable) {
            return false;
        }
    }

    public function markStored(int $siteId, array $sends, int $seconds): void
    {
        foreach ($sends as $send) {
            try {
                $this->apcu->store(self::PREFIX.'batch:'.$siteId.':'.$send, 1, $seconds);
            } catch (Throwable) {
                // The events are stored; only the protection against a replay is lost.
            }
        }
    }

    public function claim(int $siteId, string $send, int $seconds): bool
    {
        try {
            $key = self::PREFIX.'batch:'.$siteId.':'.$send;

            // add() fails both when the key is there and when APCu is full: only the first is a replay.
            return $this->apcu->add($key, 1, $seconds) || $this->apcu->fetch($key) === false;
        } catch (Throwable) {
            return true;
        }
    }

    public function release(int $siteId, array $sends): void
    {
        foreach ($sends as $send) {
            try {
                $this->apcu->delete(self::PREFIX.'batch:'.$siteId.':'.$send);
            } catch (Throwable) {
                // The mark expires on its own.
            }
        }
    }
}
