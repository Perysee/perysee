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

namespace App\Console\Commands;

use App\Analytics\Ingestion\VisitorCounter;
use App\Analytics\InstanceHealth;
use App\Analytics\Reporting\ReportCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Retention of what the event values feature keeps: the remembered order identifiers, and the daily property
 * counters. It runs on its own schedule so that the idle maintenance pass costs no query more.
 */
class PruneEventValues extends Command
{
    protected $signature = 'perysee:prune-event-values {--limit=1000 : Maximum rows to delete per table}';

    protected $description = 'Delete expired order identifiers and event property statistics, one bounded batch at a time';

    public function handle(InstanceHealth $health): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
        if ($limit === false) {
            $this->error('Use a limit between 1 and 10000.');

            return self::FAILURE;
        }
        $window = max(1, (int) config('perysee.order_dedup_days', 30));
        $orders = DB::table('event_order_ids')->where('created_at', '<', now('UTC')->subDays($window))->orderBy('created_at')->limit($limit)->get(['website_id', 'order_hash']);
        foreach ($orders->groupBy('website_id') as $site => $rows) {
            DB::table('event_order_ids')->where('website_id', $site)->whereIn('order_hash', $rows->pluck('order_hash'))->delete();
        }

        VisitorCounter::forgetWhenIdle();

        // Same cutoff and same guard as the other statistics: a pending event can still land in an old day.
        $cutoff = now('UTC')->subDays($health->retentionDays('stats_retention_days') + 1)->toDateString();
        $days = 0;
        if (! DB::table('events')->whereNull('processed_at')->where('received_at', '<', $cutoff)->exists()) {
            // A missing page or an error is also an event with properties: its day is here too, so an idle run asks one table only.
            foreach (DB::table('stats_event_property_daily')->where('stat_date', '<', $cutoff)->select('website_id', 'stat_date')->groupBy('stat_date', 'website_id')->orderBy('stat_date')->orderBy('website_id')->limit(max(1, intdiv($limit, 20)))->get() as $day) {
                foreach (['stats_broken_link_daily', 'stats_js_error_daily', 'stats_event_property_daily'] as $table) {
                    DB::table($table)->where('website_id', $day->website_id)->where('stat_date', $day->stat_date)->delete();
                }
                app(ReportCache::class)->bump((int) $day->website_id);
                $days++;
            }
        }
        $this->info("Deleted {$orders->count()} order identifiers and {$days} days of event properties, broken links and errors.");

        return self::SUCCESS;
    }
}
