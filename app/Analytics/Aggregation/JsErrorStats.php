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
 * Counts, per day, the JavaScript errors visitors met (tracker 1.5.0), by message, file and line, page and browser.
 * The rows of a site and a day are bounded: what exceeds the bound is counted under "(other)".
 */
class JsErrorStats
{
    public const EVENT = 'js_error';

    public const MAX_ROWS = 200;

    public const OTHER = '(other)';

    /** @var list<array{0: int, 1: string, 2: string, 3: string, 4: string, 5: string}> */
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
        if (isset($props['message'])) {
            $this->held[] = [(int) $site->id, $date, mb_substr((string) $props['message'], 0, 64), mb_substr((string) ($props['at'] ?? ''), 0, 64), mb_substr((string) $event->path, 0, 512), mb_substr((string) ($event->browser_name ?? ''), 0, 64)];
        }
    }

    /**
     * One read and one write, and nothing at all when no error was sent.
     */
    public function flush(): void
    {
        $held = $this->held;
        $this->held = [];
        if ($held === []) {
            return;
        }
        $stored = [];
        foreach (DB::table('stats_js_error_daily')->whereIn('website_id', array_values(array_unique(array_column($held, 0))))->whereIn('stat_date', array_values(array_unique(array_column($held, 1))))->get(['website_id', 'stat_date', 'row_hash', 'message']) as $row) {
            if ($row->message !== self::OTHER) {
                $stored[$row->website_id.'|'.substr((string) $row->stat_date, 0, 10)][$row->row_hash] = true;
            }
        }
        $rows = [];
        foreach ($held as [$site, $date, $message, $source, $path, $browser]) {
            $day = $site.'|'.$date;
            $hash = hash('sha256', implode("\n", [$message, $source, $path, $browser]));
            if (! isset($stored[$day][$hash])) {
                if (count($stored[$day] ?? []) >= self::MAX_ROWS) {
                    [$message, $source, $path, $browser] = [self::OTHER, '', '', ''];
                    $hash = hash('sha256', $message);
                } else {
                    $stored[$day][$hash] = true;
                }
            }
            $rows[$day.'|'.$hash] ??= ['website_id' => $site, 'stat_date' => $date, 'row_hash' => $hash, 'message' => $message, 'source' => $source, 'path' => $path, 'browser' => $browser, 'metric_count' => 0];
            $rows[$day.'|'.$hash]['metric_count']++;
        }
        foreach (array_chunk(array_values($rows), 200) as $chunk) {
            DB::table('stats_js_error_daily')->upsert($chunk, ['website_id', 'stat_date', 'row_hash'], UpsertIncrement::columns(['metric_count']));
        }
    }
}
