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

/**
 * The tables Perysee can call its own (ADR 023). A database may be shared with another application: a backup and a
 * restore only ever read, drop and write these.
 */
final class PeryseeTables
{
    /** What the Core migrations create, plus the table of the migrator. BackupRestoreTest keeps it complete. */
    public const CORE = [
        'access_log',
        'analytics_state',
        'api_tokens',
        'cache',
        'cache_locks',
        'collection_diagnostics',
        'continuity_log',
        'event_order_ids',
        'events',
        'failed_jobs',
        'funnel_versions',
        'funnels',
        'goal_sessions',
        'goal_versions',
        'goals',
        'job_batches',
        'jobs',
        'journey_report_sessions',
        'journey_reports',
        'js_error_states',
        'measured_sessions',
        'migrations',
        'module_scopes',
        'module_settings',
        'module_sites',
        'modules',
        'outgoing_mail',
        'password_reset_tokens',
        'pixel_daily',
        'pixels',
        'segment_events',
        'segment_sessions',
        'sessions',
        'share_links',
        'site_invitations',
        'site_measurement_periods',
        'site_members',
        'stats_broken_link_daily',
        'stats_crawler_daily',
        'stats_daily',
        'stats_dimension_daily',
        'stats_event_property_daily',
        'stats_goal_daily',
        'stats_hourly',
        'stats_js_error_daily',
        'stats_reading_daily',
        'stats_segment_daily',
        'stats_segment_hourly',
        'stats_visitor_daily',
        'stats_vital_daily',
        'table_size_snapshots',
        'user_recovery_codes',
        'user_sessions',
        'user_two_factor',
        'users',
        'visitor_salts',
        'visitor_seen',
        'websites',
    ];

    /** A database that recorded this migration holds the Core tables of Perysee, not namesakes. */
    public const MARKER = '2026_10_24_170631_create_websites_and_site_members_tables';

    /**
     * The tables each module migration creates, read from its source: nothing of it is run.
     *
     * @param  string  $folder  a folder of modules
     * @return array<string, list<string>> by migration name
     */
    public static function ofModules(string $folder): array
    {
        $tables = [];
        foreach (glob(rtrim($folder, '/').'/*/database/migrations/*.php') ?: [] as $file) {
            preg_match_all('/Schema::(?:create\(|rename\([^,]+,)\s*[\'"]([A-Za-z0-9_]+)[\'"]/', (string) file_get_contents($file), $found);
            $tables[basename($file, '.php')] = $found[1];
        }

        return $tables;
    }

    /** @return list<string> the names of the Core migrations of this code */
    public static function coreMigrations(): array
    {
        return array_map(fn (string $file): string => basename($file, '.php'), glob(database_path('migrations').'/*.php') ?: []);
    }

    /**
     * @param  array<string, list<string>>  $modules  from {@see self::ofModules()}
     * @param  list<string>  $recorded  the migrations a database has run
     * @return list<string> the module tables those migrations created
     */
    public static function recorded(array $modules, array $recorded): array
    {
        return array_values(array_unique(array_merge([], ...array_values(array_intersect_key($modules, array_flip($recorded))))));
    }
}
