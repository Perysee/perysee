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

use Illuminate\Support\Facades\DB;

/**
 * Counts, per day, the addresses that were not found and where the link to each was (tracker 1.5.0). The pairs of a
 * site and a day are bounded: what exceeds the bound is counted under "(other)".
 */
class BrokenLinkStats
{
    public const EVENT = 'not_found';

    public const MAX_PAIRS = 200;

    public const OTHER = '(other)';

    /** @var list<array{0: int, 1: string, 2: string, 3: string}> */
    private array $held = [];

    public function begin(): void
    {
        $this->held = [];
    }

    public function ingest(object $event, object $site, string $date): void
    {
        if ($event->event_type !== 2 || $event->event_name !== self::EVENT || ($event->event_props ?? null) === null) {
            return;
        }
        $props = json_decode($event->event_props, true, flags: JSON_THROW_ON_ERROR);
        if (isset($props['path'])) {
            $this->held[] = [(int) $site->id, $date, mb_substr((string) $props['path'], 0, 64), mb_substr((string) ($props['from'] ?? ''), 0, 64)];
        }
    }

    /**
     * One read and one write, and nothing at all when no page was missing.
     */
    public function flush(): void
    {
        $held = $this->held;
        $this->held = [];
        if ($held === []) {
            return;
        }
        $stored = [];
        foreach (DB::table('stats_broken_link_daily')->whereIn('website_id', array_values(array_unique(array_column($held, 0))))->whereIn('stat_date', array_values(array_unique(array_column($held, 1))))->get(['website_id', 'stat_date', 'link_hash', 'path']) as $row) {
            if ($row->path !== self::OTHER) {
                $stored[$row->website_id.'|'.substr((string) $row->stat_date, 0, 10)][$row->link_hash] = true;
            }
        }
        $rows = [];
        foreach ($held as [$site, $date, $path, $source]) {
            $day = $site.'|'.$date;
            $hash = hash('sha256', $path."\n".$source);
            if (! isset($stored[$day][$hash])) {
                if (count($stored[$day] ?? []) >= self::MAX_PAIRS) {
                    [$path, $source] = [self::OTHER, ''];
                    $hash = hash('sha256', $path."\n".$source);
                } else {
                    $stored[$day][$hash] = true;
                }
            }
            $rows[$day.'|'.$hash] ??= ['website_id' => $site, 'stat_date' => $date, 'link_hash' => $hash, 'path' => $path, 'source' => $source, 'metric_count' => 0];
            $rows[$day.'|'.$hash]['metric_count']++;
        }
        foreach (array_chunk(array_values($rows), 200) as $chunk) {
            DB::table('stats_broken_link_daily')->upsert($chunk, ['website_id', 'stat_date', 'link_hash'], UpsertIncrement::columns(['metric_count']));
        }
    }
}
