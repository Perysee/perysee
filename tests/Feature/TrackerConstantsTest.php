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

use App\Http\Controllers\TrackingController;
use Tests\TestCase;

/**
 * The configuration audit reads the tracker's session rules from config/perysee.php, while resources/js/lueur.js has
 * the same numbers in its code and does not read PHP. This test reads the script as text so that changing one without
 * the other fails here.
 */
class TrackerConstantsTest extends TestCase
{
    private function script(): string
    {
        return (string) file_get_contents(base_path('resources/js/lueur.js'));
    }

    private function constant(string $pattern, string $what): int
    {
        $this->assertSame(1, preg_match($pattern, $this->script(), $match), "lueur.js no longer matches the expected shape for {$what}: update this test and the configuration together.");

        return (int) $match[1];
    }

    public function test_the_session_inactivity_is_the_configured_one(): void
    {
        $this->assertSame(config('perysee.tracker.session_idle_ms'), $this->constant('/const idle = (\d+);/', 'the session inactivity'));
    }

    public function test_the_session_lifetime_is_the_configured_one(): void
    {
        $this->assertSame(config('perysee.tracker.session_lifetime_ms'), $this->constant('/const lifetime = (\d+);/', 'the session lifetime'));
    }

    public function test_the_cookie_max_age_cap_is_the_configured_one(): void
    {
        $this->assertSame(config('perysee.tracker.cookie_max_age_seconds'), $this->constant('/Math\.min\((\d+), Math\.ceil\(\(record\.born \+ lifetime - now\) \/ 1000\)\)/', 'the Max-Age of the cookie'));
    }

    public function test_the_cookie_is_host_only_and_named_after_the_site(): void
    {
        $script = $this->script();

        $this->assertStringNotContainsString('Domain=', $script, 'A Domain attribute would share the identifier between subdomains.');
        $this->assertMatchesRegularExpression("/const cookieName = 'perysee_lueur_' \+ site\./", $script);
        $this->assertStringContainsString("'; Path=/; SameSite=Lax; Max-Age='", $script);
    }

    public function test_the_tab_storage_holds_no_identifier_and_nothing_shared_between_domains(): void
    {
        $script = $this->script();

        // sessionStorage belongs to one origin and one tab; the key is the per-site name of the cookie.
        // localStorage outlives the tab: it holds one flag without identifier, written only when the visitor opens
        // ?perysee=ignore on the site, and removed by ?perysee=count.
        $this->assertSame(1, substr_count($script, 'localStorage.setItem('), 'One place writes the local storage.');
        $this->assertStringContainsString("if (choice === 'ignore') window.localStorage.setItem('perysee_ignore', '1');", $script);
        $this->assertSame(3, substr_count($script, 'localStorage.'));
        $this->assertSame(1, substr_count($script, 'window.sessionStorage.setItem('), 'One place writes the tab storage.');
        $this->assertStringContainsString('window.sessionStorage.setItem(cookieName, ', $script);
        // What waits there is the payload without its session identifier, which is read again from the cookie when it leaves.
        $this->assertStringContainsString('Object.assign({}, payload, { session: undefined })', $script);
    }

    public function test_the_delivery_limits_are_the_collector_ones(): void
    {
        $script = $this->script();

        $this->assertSame(TrackingController::BATCH_ITEMS, $this->constant('/pending\.length > (\d+)\) pending\.shift\(\)/', 'the size of the queue'));
        $this->assertSame(TrackingController::BATCH_ITEMS - 1, $this->constant('/else if \(pending\.length > (\d+)\) flush\(\)/', 'the immediate send'));
        $this->assertSame(TrackingController::MAX_AGE_SECONDS * 1000, (int) (float) $this->constant('/now - item\[1\] <= (\d+e\d+)/', 'the oldest event sent'));
        $this->assertStringContainsString('[429, 503, 508].includes(status)', $script);
    }

    public function test_the_tracker_version_follows_the_delivery_change(): void
    {
        // 1.2.0 groups the sends and stores them with an `age` (ADR 015): received_at may move back by up to 15 minutes.
        $this->assertTrue(version_compare(config('perysee.tracker_version'), '1.2.0', '>='));
    }

    public function test_the_values_are_whole_and_ordered(): void
    {
        $this->assertSame(0, config('perysee.tracker.session_idle_ms') % 1000);
        $this->assertGreaterThan(config('perysee.tracker.session_idle_ms'), config('perysee.tracker.session_lifetime_ms'));
        $this->assertLessThanOrEqual(config('perysee.tracker.session_idle_ms') / 1000, config('perysee.tracker.cookie_max_age_seconds'));
    }
}
