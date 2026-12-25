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

namespace App\Analytics\Audit;

use App\Analytics\Audit\Checks\AddressStorageCheck;
use App\Analytics\Audit\Checks\AdministratorCountCheck;
use App\Analytics\Audit\Checks\AllowedDomainsCheck;
use App\Analytics\Audit\Checks\AutoTrackingCheck;
use App\Analytics\Audit\Checks\BackupCheck;
use App\Analytics\Audit\Checks\ContinuityBreaksCheck;
use App\Analytics\Audit\Checks\CookieCheck;
use App\Analytics\Audit\Checks\CookieScopeCheck;
use App\Analytics\Audit\Checks\HttpsCheck;
use App\Analytics\Audit\Checks\MeasurementModeCheck;
use App\Analytics\Audit\Checks\PixelConsentCheck;
use App\Analytics\Audit\Checks\RawRetentionCheck;
use App\Analytics\Audit\Checks\SchedulerCheck;
use App\Analytics\Audit\Checks\StatsRetentionCheck;
use App\Analytics\Audit\Checks\StorageBudgetCheck;
use App\Analytics\Audit\Checks\TwoFactorCheck;
use App\Analytics\Audit\Checks\VersionCheck;
use App\Analytics\InstanceHealth;
use App\Models\Website;
use App\Modules\ModuleApi;
use Illuminate\Http\Request;

/**
 * Runs the checks in order and collects their findings (ADR 009). It reads and writes nothing itself. A check that
 * throws becomes an "unavailable" finding, so that one unreadable source never costs the administrator the page.
 */
final class ConfigurationAudit
{
    /** @param  list<Check>|null  $checks  Replaces the default registry (tests, and later the modules). */
    public function __construct(private readonly ?array $checks = null) {}

    /** The checks of the registry, in the order of the page. @return list<Check> */
    public function checks(AuditProfile $profile): array
    {
        return $this->checks ?? [
            new RawRetentionCheck, new StatsRetentionCheck,
            new MeasurementModeCheck, new CookieCheck, ...($profile->cnil === null ? [] : [new CookieScopeCheck]), new AddressStorageCheck,
            new AllowedDomainsCheck, new AutoTrackingCheck, new PixelConsentCheck,
            new HttpsCheck, new SchedulerCheck, new BackupCheck, new VersionCheck, new StorageBudgetCheck,
            new TwoFactorCheck, new AdministratorCountCheck,
            new ContinuityBreaksCheck,
        ];
    }

    /** What a site's audit leaves out: the operation of the instance, which says nothing about how a site measures. */
    public const INSTANCE_ONLY = ['instance.scheduler', 'instance.backup', 'instance.version', 'instance.storage', 'access.two_factor', 'access.administrators'];

    /**
     * The audit of one site: its own settings and the instance settings that concern its data (retention, addresses,
     * HTTPS), read the same way as the page of administrators. Read-only, for modules that print it.
     *
     * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::SITE_AUDIT_SINCE}.
     *
     * @return list<Finding>
     */
    public function forSite(Website $site, AuditProfile $profile, ?Request $request = null): array
    {
        $context = new AuditContext($profile, app(InstanceHealth::class), $request ?? request(), $site);
        $checks = array_values(array_filter($this->checks($profile), fn (Check $check): bool => ! in_array($check->id(), self::INSTANCE_ONLY, true)));

        return (new self($checks))->run($context);
    }

    /**
     * How a site measures, as plain values for a document: the settings the audit reads, and the fixed behaviour of
     * the tracker (lueur.js honours Do Not Track and Global Privacy Control; no visitor address is stored).
     *
     * @api Part of module API 1, see {@see self::forSite()}.
     *
     * @return array{tracking_mode: string, consent_required: bool, cookie: bool, cookie_max_age_seconds: int, session_lifetime_hours: int, excluded_paths: list<string>, allowed_domains: list<string>, respects_do_not_track: bool, respects_global_privacy_control: bool, stores_visitor_addresses: bool, counts_daily_visitors: bool, raw_retention_days: int, stats_retention_days: int}
     */
    public function measurementOf(Website $site): array
    {
        $health = app(InstanceHealth::class);
        $saved = $health->many(['raw_retention_days', 'stats_retention_days']);
        $retention = fn (string $name): int => isset($saved[$name]) ? (int) $saved[$name] : $health->defaultRetentionDays($name);

        return [
            'tracking_mode' => (string) $site->tracking_mode,
            'consent_required' => (bool) $site->consent_required,
            // Only the sessions mode sets a cookie (lueur.js).
            'cookie' => $site->tracking_mode === 'sessions',
            'cookie_max_age_seconds' => (int) config('perysee.tracker.cookie_max_age_seconds'),
            'session_lifetime_hours' => intdiv((int) config('perysee.tracker.session_lifetime_ms'), 3600000),
            'excluded_paths' => array_values($site->excluded_paths ?? []),
            'allowed_domains' => array_values($site->allowed_domains ?? []),
            'respects_do_not_track' => true,
            'respects_global_privacy_control' => true,
            'stores_visitor_addresses' => false,
            // A hash of address and browser under a salt of the day (ADR 022).
            'counts_daily_visitors' => (bool) $site->track_visitors,
            'raw_retention_days' => $retention('raw_retention_days'),
            'stats_retention_days' => $retention('stats_retention_days'),
        ];
    }

    /** @return list<Finding> */
    public function run(AuditContext $context): array
    {
        $findings = [];
        foreach ($this->checks($context->profile) as $check) {
            try {
                $findings[] = $check->run($context);
            } catch (\Throwable $failure) {
                // The cause goes to the log; the page only says that the check could not run.
                report($failure);
                $findings[] = Finding::unavailable($check->id());
            }
        }

        return $findings;
    }
}
