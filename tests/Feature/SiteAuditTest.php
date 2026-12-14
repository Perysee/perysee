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

namespace Tests\Feature;

use App\Analytics\Audit\AuditProfile;
use App\Analytics\Audit\ConfigurationAudit;
use App\Analytics\Audit\Finding;
use App\Analytics\Continuity\ContinuityLog;
use App\Installation\InstallationState;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The audit of one site, for the modules that print it (ADR 009, 017): only its settings and those of the instance that concern it. */
class SiteAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    public function test_the_audit_of_a_site_reads_that_site_only_and_leaves_out_the_instance_operations(): void
    {
        $site = Website::factory()->create(['name' => 'Acme', 'tracking_mode' => 'pageviews', 'consent_required' => false]);
        Website::factory()->create(['name' => 'Other', 'tracking_mode' => 'sessions', 'consent_required' => false]);

        $findings = app(ConfigurationAudit::class)->forSite($site, AuditProfile::cnil());
        $ids = array_map(fn (Finding $finding): string => $finding->id, $findings);

        $this->assertContains('measurement.mode_consent', $ids);
        $this->assertContains('retention.stats', $ids);
        foreach (['instance.scheduler', 'instance.backup', 'instance.version', 'instance.storage', 'access.two_factor', 'access.administrators'] as $instanceOnly) {
            $this->assertNotContains($instanceOnly, $ids);
        }
        $mode = collect($findings)->firstWhere('id', 'measurement.mode_consent');
        $this->assertSame(Finding::OK, $mode->status, 'the other site, in sessions mode without consent, is not this site');
        $this->assertStringNotContainsString('Other', $mode->explanation.$mode->value);
    }

    public function test_a_site_that_does_not_meet_the_profile_is_reported_as_such(): void
    {
        $site = Website::factory()->create(['name' => 'Acme', 'tracking_mode' => 'sessions', 'consent_required' => false]);

        // The generic profile treats only the pageviews mode as compatible with measuring without a choice.
        $mode = collect(app(ConfigurationAudit::class)->forSite($site, AuditProfile::generic()))->firstWhere('id', 'measurement.mode_consent');

        $this->assertSame(Finding::ATTENTION, $mode->status);
        $this->assertStringContainsString('Acme', $mode->explanation);
    }

    public function test_the_continuity_breaks_of_another_site_are_not_counted(): void
    {
        $site = Website::factory()->create(['name' => 'Acme']);
        $other = Website::factory()->create(['name' => 'Other']);
        app(ContinuityLog::class)->record('consent', $other->id, ContinuityLog::BREAKS, 'all', ['from' => true, 'to' => false]);

        $breaks = collect(app(ConfigurationAudit::class)->forSite($site, AuditProfile::generic()))->firstWhere('id', 'history.continuity');

        $this->assertSame(Finding::OK, $breaks->status);
    }

    public function test_the_measurement_settings_of_a_site_are_summed_up_for_a_document(): void
    {
        $site = Website::factory()->create(['tracking_mode' => 'sessions', 'consent_required' => true, 'excluded_paths' => ['/admin']]);

        $settings = app(ConfigurationAudit::class)->measurementOf($site);

        $this->assertSame('sessions', $settings['tracking_mode']);
        $this->assertTrue($settings['consent_required']);
        $this->assertTrue($settings['cookie']);
        $this->assertSame(['/admin'], $settings['excluded_paths']);
        $this->assertTrue($settings['respects_do_not_track']);
        $this->assertTrue($settings['respects_global_privacy_control']);
        $this->assertSame(1800, $settings['cookie_max_age_seconds']);
        $this->assertIsInt($settings['stats_retention_days']);
        $this->assertIsInt($settings['raw_retention_days']);
        $this->assertFalse($settings['stores_visitor_addresses']);
    }
}
