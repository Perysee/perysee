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

use App\Funnels\ArchiveFunnel;
use App\Funnels\CreateFunnel;
use App\Funnels\FunnelArchived;
use App\Funnels\FunnelDefinition;
use App\Funnels\UpdateFunnel;
use App\Installation\InstallationState;
use App\Models\Website;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The funnel actions on their own, as a module or the assistant would call them: no request, no authorisation. */
class FunnelActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    /** @param list<array<string, string>>|null $steps */
    private function definition(?array $steps = null, string $name = 'Checkout'): FunnelDefinition
    {
        return FunnelDefinition::fromInput(['name' => $name, 'steps' => $steps ?? [['type' => 'path', 'value' => '/cart?x=1', 'label' => 'Cart'], ['type' => 'event', 'value' => 'purchase', 'label' => '']]]);
    }

    public function test_the_definition_normalises_paths_and_drops_empty_labels(): void
    {
        $definition = $this->definition();

        $this->assertSame('Checkout', $definition->name);
        $this->assertSame([['type' => 'path', 'value' => '/cart', 'label' => 'Cart'], ['type' => 'event', 'value' => 'purchase']], $definition->steps);
    }

    public function test_the_definition_refuses_what_the_form_refuses(): void
    {
        $step = ['type' => 'event', 'value' => 'ok'];
        foreach ([
            'steps' => [$step],
            'steps.1.value' => [$step, ['type' => 'event', 'value' => '1 bad']],
            'steps.0.type' => [['type' => 'prefix', 'value' => '/'], $step],
        ] as $key => $steps) {
            try {
                $this->definition($steps);
                $this->fail('Accepted '.$key);
            } catch (ValidationException $error) {
                $this->assertArrayHasKey($key, $error->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $this->definition(array_fill(0, FunnelDefinition::MAX_STEPS + 1, $step));
    }

    public function test_creating_writes_version_one(): void
    {
        $site = Website::factory()->create();

        $id = app(CreateFunnel::class)($site, $this->definition());

        $this->assertSame(1, (int) DB::table('funnels')->where('id', $id)->value('current_version'));
        $version = DB::table('funnel_versions')->where('funnel_id', $id)->first();
        $this->assertSame(1, (int) $version->version);
        $this->assertSame($this->definition()->steps, json_decode($version->steps, true));
    }

    public function test_updating_adds_a_version_and_an_archived_funnel_is_refused(): void
    {
        $site = Website::factory()->create();
        $id = app(CreateFunnel::class)($site, $this->definition());

        $this->assertSame(2, app(UpdateFunnel::class)($site, $id, $this->definition(name: 'Renamed')));
        $this->assertSame('Renamed', DB::table('funnels')->where('id', $id)->value('name'));
        $this->assertDatabaseCount('funnel_versions', 2);

        app(ArchiveFunnel::class)($site, $id);
        $this->assertNotNull(DB::table('funnels')->where('id', $id)->value('archived_at'));
        $this->expectException(FunnelArchived::class);
        app(UpdateFunnel::class)($site, $id, $this->definition());
    }

    public function test_a_funnel_of_another_site_is_not_found(): void
    {
        $id = app(CreateFunnel::class)(Website::factory()->create(), $this->definition());

        $this->expectException(RecordNotFoundException::class);
        app(ArchiveFunnel::class)(Website::factory()->create(), $id);
    }
}
