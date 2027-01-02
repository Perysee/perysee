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

namespace App\Analytics\Aggregation;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Daily dimension counters (stats_dimension_daily), gathered in memory and written once per batch by the aggregator
 * and by the closing of sessions. A count may be negative when a late event moves a session entry; the rows that end
 * at zero within a batch are not written.
 */
final class DimensionCounters
{
    /** @var array<string, array{website_id: int, stat_date: string, dimension_type: string, dimension_hash: string, dimension_value: string, metric_count: int}> */
    private array $rows = [];

    public function add(int $site, string $date, string $type, string $value, int $count = 1): void
    {
        $hash = hash('sha256', $value);
        $key = implode('|', [$site, $date, $type, $hash]);
        $this->rows[$key] ??= ['website_id' => $site, 'stat_date' => $date, 'dimension_type' => $type, 'dimension_hash' => $hash, 'dimension_value' => $value, 'metric_count' => 0];
        $this->rows[$key]['metric_count'] += $count;
    }

    public function flush(): void
    {
        $rows = array_filter($this->rows, fn (array $row): bool => $row['metric_count'] !== 0);
        $this->rows = [];
        if ($rows === []) {
            return;
        }
        $existing = [];
        $sites = array_values(array_unique(array_column($rows, 'website_id')));
        $dates = array_values(array_unique(array_column($rows, 'stat_date')));
        $types = array_values(array_unique(array_column($rows, 'dimension_type')));
        foreach (array_chunk(array_values(array_unique(array_column($rows, 'dimension_hash'))), 500) as $hashes) {
            // The whole primary key: without the days and types, every batch would read the site's entire history.
            foreach (DB::table('stats_dimension_daily')->whereIn('website_id', $sites)->whereIn('stat_date', $dates)->whereIn('dimension_type', $types)->whereIn('dimension_hash', $hashes)
                ->get(['website_id', 'stat_date', 'dimension_type', 'dimension_hash', 'dimension_value']) as $row) {
                $existing[implode('|', [$row->website_id, $row->stat_date, $row->dimension_type, $row->dimension_hash])] = $row->dimension_value;
            }
        }
        foreach ($rows as $key => $row) {
            if (isset($existing[$key]) && $existing[$key] !== $row['dimension_value']) {
                throw new RuntimeException('Dimension identity collision.');
            }
        }
        // MariaDB checks an inserted value against the unsigned column even when the key exists: decrements are updates.
        $added = array_filter($rows, fn (array $row): bool => $row['metric_count'] > 0);
        foreach (array_chunk(array_values($added), 200) as $chunk) {
            DB::table('stats_dimension_daily')->upsert($chunk, ['website_id', 'stat_date', 'dimension_type', 'dimension_hash'], UpsertIncrement::columns(['metric_count']));
        }
        foreach (array_filter($rows, fn (array $row): bool => $row['metric_count'] < 0) as $row) {
            $updated = DB::table('stats_dimension_daily')->where('website_id', $row['website_id'])->where('stat_date', $row['stat_date'])->where('dimension_type', $row['dimension_type'])
                ->where('dimension_hash', $row['dimension_hash'])->where('metric_count', '>=', -$row['metric_count'])->decrement('metric_count', -$row['metric_count']);
            if ($updated !== 1) {
                throw new RuntimeException('Cannot move a dimension count outside the retained statistics.');
            }
        }
    }
}
