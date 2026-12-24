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

namespace App\Analytics\Aggregation;

use App\Analytics\InstanceHealth;
use Illuminate\Support\Facades\DB;

/**
 * The events that could not be consolidated. Their `processed_at` holds a mark no real consolidation writes: they are
 * not "waiting", so they hold back neither session closing, the purges, the alerts nor the reports, and nothing
 * counts or deletes them. They leave with their site.
 */
class Quarantine
{
    public const MARK = '1000-01-01 00:00:00.000';

    private const STATE = 'aggregate_quarantine';

    public function __construct(private InstanceHealth $health) {}

    public function add(int $eventId): void
    {
        DB::table('events')->where('id', $eventId)->update(['processed_at' => self::MARK]);
        $this->health->put(self::STATE, ['version' => config('perysee.version')]);
    }

    /** Puts back in the queue what an earlier version of Perysee set aside. Returns whether there was any. */
    public function retryAfterUpdate(): bool
    {
        $stored = $this->health->get(self::STATE);
        if ($stored === null || $stored['version'] === config('perysee.version')) {
            return false;
        }
        $this->health->put(self::STATE, null);

        return DB::table('events')->where('processed_at', self::MARK)->update(['processed_at' => null]) > 0;
    }

    public function count(): int
    {
        return DB::table('events')->where('processed_at', self::MARK)->count();
    }
}
