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

return [
    'version' => '0.35.3',
    // Version of the tracker script (public/tracker/lueur.v1.js, built from resources/js/lueur.js), which has no version of
    // its own: raise it when a change of the script can move the figures. 1.0.0 counted pageviews and events; 1.1.0 added
    // the value, props and id of an event; 1.2.0 groups the sends, backs off and sends again what waited, with its `age`
    // (ADR 015). 1.7.0 ignores automated browsers (navigator.webdriver) and sends again after a 500, 502 or 504.
    // FinalizeUpdate writes a continuity note when it changes (ADR 009).
    'tracker_version' => '1.7.0',
    // What the tracker does with its session cookie, as the configuration audit reads it. resources/js/lueur.js has the
    // same numbers written in its code and does not read this file; TrackerConstantsTest fails when they differ, so
    // change both together (and raise tracker_version, since the figures of a session depend on them).
    'tracker' => [
        // A session ends after this many milliseconds without a page view or event.
        'session_idle_ms' => 1800000,
        // A session ends this many milliseconds after it began, whatever the activity: the cookie is never renewed past it.
        'session_lifetime_ms' => 86400000,
        // Max-Age of the cookie, in seconds, at most: it is renewed at each page view up to the end of the lifetime.
        'cookie_max_age_seconds' => 1800,
    ],
    'modules_path' => env('PERYSEE_MODULES_PATH', storage_path('app/modules')),
    // "docker" when the instance runs from the image built by the Docker installer: code is replaced by rebuilding
    // the image, never in place, so the in-place updater refuses to run.
    'install_mode' => env('PERYSEE_INSTALL_MODE', 'standard'),
    // A VPS installed without Docker says so with PERYSEE_LOCAL_AI=true to allow a local service on its own network
    // (a language model served by Ollama, see App\Support\Outbound\LocalNetwork). Never on shared hosting.
    'local_ai' => (bool) env('PERYSEE_LOCAL_AI', false),
    'update' => [
        'check' => (bool) env('PERYSEE_UPDATE_CHECK', true),
        'repository' => env('PERYSEE_UPDATE_REPOSITORY', 'Perysee/perysee'),
        // Imposes the automatic updates (off, patch or minor) instead of the setting of the administration page.
        'auto' => env('PERYSEE_AUTO_UPDATE'),
    ],
    // Set PERYSEE_MODULES=false to start Perysee without loading any module (recovery when a module breaks the instance).
    'modules_enabled' => (bool) env('PERYSEE_MODULES', true),
    // A module that fails this many times within `window` seconds is put in quarantine (disabled, data kept).
    'module_failures' => [
        'window' => 600,
        'threshold' => ['stable' => 20, 'beta' => 10, 'experimental' => 5],
    ],
    // Domain events (module events): after this many milliseconds spent delivering one event, the listeners left are skipped.
    'module_events' => ['budget_ms' => 2000],
    'modules_backup_path' => env('PERYSEE_MODULES_BACKUP_PATH', storage_path('app/modules-backup')),
    // The public catalog of free official modules. PERYSEE_MODULE_CATALOG=false turns every call to it off.
    'module_catalog' => [
        'enabled' => (bool) env('PERYSEE_MODULE_CATALOG', true),
        'url' => env('PERYSEE_MODULE_CATALOG_URL', 'https://api.perysee.com/api/v1/catalog/modules'),
        'keys_path' => resource_path('module-keys.json'),
    ],
    // The license of this instance (app/Licensing). Nothing is sent before an administrator activates one.
    'licensing' => [
        'api_url' => env('PERYSEE_LICENSING_URL', 'https://api.perysee.com'),
        // A license stays valid this many days after Perysee last confirmed it, so an outage never cuts anyone off.
        'offline_days' => 14,
        'keys_path' => resource_path('license-keys.json'),
    ],
    'module_uploads' => (bool) env('PERYSEE_MODULE_UPLOADS', true),
    'module_upload_max_kb' => (int) env('PERYSEE_MODULE_UPLOAD_MAX_KB', 20480),
    'geoip_path' => env('PERYSEE_GEOIP_PATH'),
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', env('PERYSEE_TRUSTED_PROXIES', ''))))),
    'installation_path' => storage_path('app/private/installation'),
    'environment_path' => app()->environmentFilePath(),
    'aggregate' => [
        'batch' => (int) env('PERYSEE_AGGREGATE_BATCH', 500),
        'budget_seconds' => (int) env('PERYSEE_AGGREGATE_BUDGET_SECONDS', 15),
    ],
    'raw_retention_days' => (int) env('PERYSEE_RAW_RETENTION_DAYS', 90),
    // Default retention of the daily statistics, in days, for an instance whose administrator never saved a value
    // (InstanceHealth::retentionDays). A saved value always wins; changing this changes those instances.
    'stats_retention_days' => 1095,
    // How long the identifier of an order is remembered to ignore a reloaded confirmation page (ADR 008).
    'order_dedup_days' => (int) env('PERYSEE_ORDER_DEDUP_DAYS', 30),
    // A site that has received events but none for this many days is flagged as silent.
    'silent_site_days' => (int) env('PERYSEE_SILENT_SITE_DAYS', 3),
    // The collector (/api/collect) accepts this many events from one address for one site in `decay_seconds`. Vitals and
    // pixels have the same limit, counted apart. Raise it when many visitors share one address (an office, a school).
    'collect' => [
        'rate_limit' => [
            'max_attempts' => max(1, (int) env('PERYSEE_COLLECT_RATE_LIMIT', 120)),
            'decay_seconds' => max(1, (int) env('PERYSEE_COLLECT_RATE_SECONDS', 60)),
        ],
    ],
    // Short cache of the costly reports, made stale by every aggregation of the site (App\Analytics\Reporting\ReportCache).
    'report_cache' => ['enabled' => (bool) env('PERYSEE_REPORT_CACHE', true), 'ttl' => 900],
    'redis_enabled' => (bool) env('PERYSEE_REDIS_ENABLED', false),
    'landing_url' => env('PERYSEE_LANDING_URL', 'https://perysee.com'),
    'docs_url' => env('PERYSEE_DOCS_URL', 'https://docs.perysee.com'),
    'repository_url' => env('PERYSEE_REPOSITORY_URL', 'https://github.com/Perysee/perysee'),
    // Read API (/api/v1): requests a minute per token (an owner picks within min..max) and an optional ceiling on a token's lifetime.
    'api' => [
        'default_rate' => 60,
        'min_rate' => 10,
        'max_rate' => (int) env('PERYSEE_API_MAX_RATE', 300),
        'max_expiry_days' => env('PERYSEE_API_MAX_EXPIRY_DAYS') !== null ? (int) env('PERYSEE_API_MAX_EXPIRY_DAYS') : null,
    ],
];
