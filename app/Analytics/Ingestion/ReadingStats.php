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

namespace App\Analytics\Ingestion;

use App\Analytics\Aggregation\UpsertIncrement;
use App\Models\Website;
use Illuminate\Support\Facades\DB;

/**
 * The daily counters of reading (tracker 1.6.0): the time a page was on screen and how far down it was seen. A view is
 * counted by its first send; later ones only add the time and the depths reached since. No event is stored.
 */
class ReadingStats
{
    public const DEPTHS = [25, 50, 75, 100];

    public function __construct(private readonly DailyPageRows $pages) {}

    public function record(Website $site, string $path, int $seconds, int $depth, int $from, bool $first): void
    {
        $date = now($site->timezone)->toDateString();
        $path = $this->pages->path('stats_reading_daily', $site, $date, $path);
        $values = ['website_id' => $site->id, 'stat_date' => $date, 'path_hash' => hash('sha256', $path), 'path' => $path, 'views' => (int) $first, 'seconds' => $seconds];
        foreach (self::DEPTHS as $level) {
            $values['depth_'.$level] = (int) ($depth >= $level && ($first || $from < $level));
        }
        DB::table('stats_reading_daily')->upsert([$values], ['website_id', 'stat_date', 'path_hash'], UpsertIncrement::columns(['views', 'seconds', ...array_map(fn (int $level): string => 'depth_'.$level, self::DEPTHS)]));
    }
}
