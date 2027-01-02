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

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Holds the reads of a piece of work to their plan on MariaDB: every SELECT is run again under ANALYZE, which reports
 * how the optimizer reached each table and how many rows it actually read. A full scan, or more rows than the caller
 * allows, fails the test. The database needs enough rows for the optimizer to prefer an index.
 */
trait QueryPlan
{
    /**
     * Runs `$work` and checks every SELECT it made on one of `$tables`: no full scan, at most `$maxRows` rows read. Each
     * one is analyzed as soon as it has run, before the work deletes or adds the rows it read.
     *
     * @param  list<string>  $tables
     */
    protected function assertBoundedReads(array $tables, int $maxRows, callable $work): void
    {
        $plans = [];
        $checked = [];
        $listening = true;
        DB::listen(function ($query) use ($tables, &$plans, &$checked, &$listening): void {
            if (! $listening || ! preg_match('/^\s*\(?\s*select\b/i', $query->sql) || preg_match('/get_lock|release_lock|is_used_lock/i', $query->sql)) {
                return;
            }
            $named = array_filter($tables, fn (string $table): bool => (bool) preg_match('/\b'.$table.'\b/', $query->sql));
            if ($named === []) {
                return;
            }
            $checked += array_fill_keys($named, true);
            $listening = false;
            $plans[] = [$query->sql, DB::select('ANALYZE '.$query->sql, $query->bindings)];
            $listening = true;
        });
        try {
            $work();
        } finally {
            $listening = false;
        }
        foreach ($plans as [$sql, $plan]) {
            foreach ($plan as $step) {
                if (! in_array($step->table, $tables, true)) {
                    continue;
                }
                $explain = $step->table.' '.$step->type.' key='.$step->key.' read='.$step->r_rows.' '.$step->Extra."\n".$sql;
                $this->assertNotSame('ALL', $step->type, 'Full table scan: '.$explain);
                $this->assertLessThanOrEqual($maxRows, (float) $step->r_rows, 'Unbounded read: '.$explain);
                if (getenv('PERYSEE_MEASURE_BUDGETS')) {
                    fwrite(STDERR, "\n[plan] ".strtok($explain, "\n"));
                }
            }
        }
        $this->assertSame([], array_values(array_diff($tables, array_keys($checked))), 'No SELECT was made on these tables.');
    }
}
