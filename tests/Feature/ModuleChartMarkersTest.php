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

use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use App\Modules\ModuleExtensions;
use App\Modules\ModuleScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleChartMarkersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    public function test_module_markers_of_the_period_reach_every_report_with_a_chart(): void
    {
        $site = $this->memberSite();
        $seen = [];
        app(ModuleExtensions::class)->chartMarkers('demo', function (Website $for, string $from, string $to) use (&$seen): array {
            $seen[] = [$for->id, $from, $to];

            return [['date' => '2026-10-20', 'label' => 'Launch', 'description' => 'New pricing page']];
        });
        $expected = [['module' => 'demo', 'date' => '2026-10-20', 'label' => 'Launch', 'description' => 'New pricing page']];

        foreach (['', '/overview', '/sources'] as $path) {
            $this->get('/sites/'.$site->id.$path.'?from=2026-10-18&to=2026-10-24')->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('moduleMarkers', $expected));
        }
        $this->assertSame([$site->id, '2026-10-18', '2026-10-24'], $seen[0]);
    }

    public function test_markers_are_cleaned_bounded_and_kept_inside_the_period(): void
    {
        $site = $this->memberSite();
        app(ModuleExtensions::class)->chartMarkers('demo', fn (): array => [
            ['date' => '2026-10-01', 'label' => 'Before the period'],
            ['date' => 'not a date', 'label' => 'Broken'],
            ['date' => '2026-10-19', 'label' => ''],
            ['date' => '2026-10-19', 'label' => "Line\nbreak ".str_repeat('x', 100), 'description' => 5],
            ...array_fill(0, 150, ['date' => '2026-10-20', 'label' => 'Many']),
        ]);

        $markers = app(ModuleExtensions::class)->markers($site, '2026-10-18', '2026-10-24');

        $this->assertCount(100, $markers);
        $this->assertSame(['module' => 'demo', 'date' => '2026-10-19', 'label' => 'Line break '.str_repeat('x', 69), 'description' => null], $markers[0]);
    }

    public function test_a_failing_module_or_one_inactive_on_the_site_adds_nothing(): void
    {
        $site = $this->memberSite();
        $other = Website::factory()->create();
        $extensions = app(ModuleExtensions::class);
        $extensions->chartMarkers('broken', fn (): array => throw new \RuntimeException('down'));
        $extensions->chartMarkers('elsewhere', fn (): array => [['date' => '2026-10-20', 'label' => 'Not here']]);
        app(ModuleScope::class)->limitTo('elsewhere', [$other->id]);

        $this->assertSame([], $extensions->markers($site, '2026-10-18', '2026-10-24'));
        $this->get('/sites/'.$site->id.'/overview?from=2026-10-18&to=2026-10-24')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('moduleMarkers', []));
    }

    private function memberSite(): Website
    {
        $user = User::factory()->create();
        $site = Website::factory()->create(['timezone' => 'UTC']);
        $site->members()->attach($user, ['role' => 'owner']);
        $this->actingAs($user);

        return $site;
    }
}
