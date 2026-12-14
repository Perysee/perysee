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

use App\Analytics\Hosting\HostingReport;
use App\Analytics\Hosting\HostingSamples;
use App\Installation\InstallationState;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\QueryBudget;
use Tests\TestCase;

/**
 * The "Your hosting" card of the Health page: each rule gives the right state for simulated values, the card is for
 * administrators only, shows no path nor secret, and keeps the Health page within its query budget.
 */
class HostingReportTest extends TestCase
{
    use QueryBudget;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    /** Facts of a well-configured host; each case changes one of them. */
    private function facts(array $override = []): array
    {
        return $override + [
            'php_version' => '8.4.3', 'opcache' => true, 'apcu' => 'shared', 'intl' => true,
            'memory_limit' => 512 * 1048576, 'max_execution_time' => 120, 'cron_minutes' => 1.0,
            'config_cached' => true, 'events_cached' => false, 'disk_free' => 20 * 1073741824,
            'cache_files' => ['files' => 120, 'bytes' => 400000, 'more' => false],
            'mail' => ['pending' => 0, 'capped' => false, 'suspended' => null, 'hourly_cap' => 100],
            'aggregations' => ['passes' => 900, 'average_ms' => 800, 'longest_ms' => 2400],
        ];
    }

    private function state(array $override, string $code): array
    {
        $rows = collect(app(HostingReport::class)->rows($this->facts($override)))->keyBy('code');

        return $rows[$code] ?? [];
    }

    public function test_a_well_configured_host_is_all_good_with_no_action(): void
    {
        $rows = app(HostingReport::class)->rows($this->facts());

        $this->assertSame(['php', 'opcache', 'apcu', 'intl', 'memory_limit', 'max_execution_time', 'cron', 'framework_caches', 'disk', 'mail', 'aggregation'], array_column($rows, 'code'));
        $this->assertSame([HostingReport::GOOD], array_values(array_unique(array_column($rows, 'state'))));
        $this->assertSame([null], array_values(array_unique(array_column($rows, 'action'))));
    }

    /** @return iterable<string, array{array<string, mixed>, string, string, ?string}> a change, the row, its state and a word of its action */
    public static function rules(): iterable
    {
        yield 'old PHP' => [['php_version' => '8.2.20'], 'php', 'fix', 'Select PHP Version'];
        yield 'PHP 8.3' => [['php_version' => '8.3.1'], 'php', 'good', null];
        yield 'no OPcache' => [['opcache' => false], 'opcache', 'fix', 'opcache'];
        yield 'APCu per process' => [['apcu' => 'private'], 'apcu', 'watch', 'PHP-FPM'];
        yield 'APCu off' => [['apcu' => 'unavailable'], 'apcu', 'watch', 'tick apcu'];
        yield 'APCu being checked' => [['apcu' => 'pending'], 'apcu', 'good', null];
        yield 'no intl' => [['intl' => false], 'intl', 'watch', 'intl'];
        yield '64M of memory' => [['memory_limit' => 64 * 1048576], 'memory_limit', 'fix', 'memory_limit to 256M'];
        yield '128M of memory' => [['memory_limit' => 128 * 1048576], 'memory_limit', 'watch', 'memory_limit to 256M'];
        yield 'unlimited memory' => [['memory_limit' => null], 'memory_limit', 'good', null];
        yield '20 seconds' => [['max_execution_time' => 20], 'max_execution_time', 'fix', 'max_execution_time to 60'];
        yield '30 seconds' => [['max_execution_time' => 30], 'max_execution_time', 'watch', 'max_execution_time'];
        yield 'cron every 5 minutes' => [['cron_minutes' => 5.0], 'cron', 'watch', '* * * * *'];
        yield 'cron every 15 minutes' => [['cron_minutes' => 15.0], 'cron', 'fix', '* * * * *'];
        yield 'cron not measured' => [['cron_minutes' => null], 'cron', 'watch', 'Cron Jobs'];
        yield 'configuration not cached' => [['config_cached' => false], 'framework_caches', 'watch', 'config:cache'];
        yield '300 MB free' => [['disk_free' => 300 * 1048576], 'disk', 'fix', 'Disk Usage'];
        yield '1 GB free' => [['disk_free' => 1073741824], 'disk', 'watch', 'Disk Usage'];
        yield 'disk unreadable' => [['disk_free' => null], 'disk', 'watch', 'Disk Usage'];
        yield 'mail capped' => [['mail' => ['pending' => 12, 'capped' => true, 'suspended' => null, 'hourly_cap' => 50]], 'mail', 'watch', 'hourly limit'];
        yield 'mail suspended' => [['mail' => ['pending' => 3, 'capped' => false, 'suspended' => ['category' => 'authentication'], 'hourly_cap' => 50]], 'mail', 'fix', 'Settings, Mail'];
        yield 'slow consolidation' => [['aggregations' => ['passes' => 90, 'average_ms' => 6000, 'longest_ms' => 14000]], 'aggregation', 'watch', 'Resource Usage'];
        yield 'too slow consolidation' => [['aggregations' => ['passes' => 90, 'average_ms' => 12000, 'longest_ms' => 15000]], 'aggregation', 'fix', 'Resource Usage'];
    }

    #[DataProvider('rules')]
    public function test_each_rule_gives_its_state_and_action(array $override, string $code, string $state, ?string $action): void
    {
        $row = $this->state($override, $code);

        $this->assertSame($state, $row['state'], json_encode($row));
        $action === null ? $this->assertNull($row['action']) : $this->assertStringContainsString($action, (string) $row['action']);
    }

    public function test_the_cron_row_says_what_a_late_scheduler_changes(): void
    {
        $this->assertStringContainsString('alerts can be up to 15 minutes late', $this->state(['cron_minutes' => 15.0], 'cron')['value']);
    }

    public function test_an_unmeasured_consolidation_hides_its_row(): void
    {
        $this->assertSame([], $this->state(['aggregations' => null], 'aggregation'));
    }

    public function test_php_sizes_are_read_like_php_ini(): void
    {
        $this->assertSame(256 * 1048576, HostingReport::bytes('256M'));
        $this->assertSame(1073741824, HostingReport::bytes('1G'));
        $this->assertSame(524288, HostingReport::bytes('512K'));
        $this->assertNull(HostingReport::bytes('-1'));
    }

    public function test_the_scheduler_interval_is_the_median_of_the_last_runs(): void
    {
        $samples = app(HostingSamples::class);
        $start = now()->getTimestamp();
        foreach ([0, 300, 600, 900, 2700, 3000] as $offset) {
            $samples->beat($start + $offset);
        }

        // One late run (30 minutes) does not move the median of five minutes.
        $this->assertSame(5.0, $samples->cronMinutes());
    }

    public function test_the_aggregation_average_covers_the_last_24_hours(): void
    {
        $samples = app(HostingSamples::class);
        $now = now()->getTimestamp();
        $samples->pass($now - 90000, 9000, 10);
        $samples->pass($now - 600, 1000, 10);
        $samples->pass($now - 60, 3000, 10);

        $this->assertSame(['passes' => 2, 'average_ms' => 2000, 'longest_ms' => 3000], $samples->aggregations($now));
    }

    public function test_the_card_is_on_the_health_page_of_an_administrator_without_path_or_secret(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        app(HostingSamples::class)->pass(now()->getTimestamp(), 1200, 40);
        $response = $this->actingAs($admin)->get('/health')->assertOk()->assertInertia(fn (Assert $page) => $page->has('hosting', 11, fn (Assert $row) => $row->hasAll(['code', 'label', 'state', 'value', 'action'])));

        $card = json_encode($response->viewData('page')['props']['hosting']);
        $this->assertStringNotContainsString(base_path(), $card);
        $this->assertStringNotContainsString(storage_path(), $card);
        foreach (array_filter([config('app.key'), config('database.connections.mariadb.password'), config('mail.mailers.smtp.password')]) as $secret) {
            $this->assertStringNotContainsString((string) $secret, $card);
        }
    }

    public function test_the_card_is_not_shown_to_someone_who_is_not_an_administrator(): void
    {
        $this->actingAs(User::factory()->create())->get('/health')->assertForbidden();
    }

    public function test_the_health_page_stays_within_its_query_budget(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        // The budget of the Health page set by AdminPagesQueryBudgetTest (28 measured): the card adds no query.
        $this->assertQueryBudget(31, fn () => $this->actingAs($admin)->get('/health')->assertOk(), 'health with the hosting card');
    }
}
