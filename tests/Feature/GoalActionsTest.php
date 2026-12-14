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

use App\Analytics\Aggregation\Goals;
use App\Goals\ArchiveGoal;
use App\Goals\CreateGoal;
use App\Goals\GoalArchived;
use App\Goals\GoalDefinition;
use App\Goals\UpdateGoal;
use App\Installation\InstallationState;
use App\Models\Website;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The goal actions on their own, as a module or the assistant would call them: no request, no authorisation. */
class GoalActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    private function definition(array $override = []): GoalDefinition
    {
        return GoalDefinition::fromInput($override + ['name' => 'Signup', 'type' => 'event', 'value' => 'signup']);
    }

    private function event(Website $site): int
    {
        return DB::table('events')->insertGetId(['website_id' => $site->id, 'received_at' => now('UTC'), 'event_type' => 1, 'path' => '/', 'tracking_mode' => 'pageviews', 'country_code' => 'FR', 'geo_available' => true, 'device_type' => 'mobile', 'dimensions_available' => true, 'source_value' => 'direct', 'consent_given' => true]);
    }

    public function test_the_definition_normalises_paths_and_applies_the_default_threshold(): void
    {
        $path = GoalDefinition::fromInput(['name' => ' Thanks ', 'type' => 'path', 'value' => '/thanks/?utm=x#top']);

        $this->assertSame(['Thanks', 'path', '/thanks/', 1], [$path->name, $path->type, $path->value, $path->threshold]);
        $this->assertSame(3, $this->definition(['threshold' => 3])->threshold);
    }

    public function test_the_definition_refuses_what_the_form_refuses_with_the_same_messages(): void
    {
        foreach ([['value' => '1 bad name'], ['type' => 'prefix'], ['threshold' => 0], ['name' => '']] as $input) {
            try {
                $this->definition($input);
                $this->fail('Accepted '.json_encode($input));
            } catch (ValidationException $error) {
                $this->assertArrayHasKey(array_key_first($input), $error->errors());
            }
        }

        try {
            $this->definition(['value' => '1 bad name']);
        } catch (ValidationException $error) {
            $this->assertSame(['Use a named event of at most 64 letters, digits, dots, underscores, colons or hyphens.'], $error->errors()['value']);
        }
    }

    public function test_creating_writes_version_one_with_the_snapshot_and_queues_the_backfill(): void
    {
        $site = Website::factory()->create();
        $last = $this->event($site);

        $id = app(CreateGoal::class)($site, $this->definition());

        $version = DB::table('goal_versions')->where('goal_id', $id)->first();
        $this->assertSame([1, 'event', 'signup', 1, $last], [(int) $version->version, $version->type, $version->value, (int) $version->threshold, (int) $version->snapshot_id]);
        $this->assertSame(1, (int) DB::table('goals')->where('id', $id)->value('current_version'));
        $this->assertTrue(app(Goals::class)->backfilling($id, 1));
    }

    public function test_a_site_without_events_queues_no_backfill(): void
    {
        $id = app(CreateGoal::class)(Website::factory()->create(), $this->definition());

        $this->assertFalse(app(Goals::class)->backfilling($id, 1));
    }

    public function test_the_limit_of_active_goals_is_enforced_and_archiving_frees_a_place(): void
    {
        $site = Website::factory()->create();
        $create = app(CreateGoal::class);
        $ids = [];
        for ($i = 1; $i <= CreateGoal::MAX_ACTIVE; $i++) {
            $ids[] = $create($site, $this->definition(['name' => 'Goal '.$i, 'value' => 'event_'.$i]));
        }

        try {
            $create($site, $this->definition(['name' => 'Sixth']));
            $this->fail('A sixth active goal was accepted.');
        } catch (ValidationException $error) {
            $this->assertSame(['A site can have at most 5 active goals. Archive one first.'], $error->errors()['name']);
        }
        $this->assertDatabaseCount('goals', CreateGoal::MAX_ACTIVE);

        // Another site has its own limit.
        $create(Website::factory()->create(), $this->definition());

        app(ArchiveGoal::class)($site, $ids[0]);
        $this->assertIsInt($create($site, $this->definition(['name' => 'Sixth'])));
    }

    public function test_creation_takes_the_site_lock_before_counting(): void
    {
        $site = Website::factory()->create();
        $statements = [];
        DB::listen(function ($query) use (&$statements): void {
            $statements[] = strtolower($query->sql);
        });

        app(CreateGoal::class)($site, $this->definition());

        $lock = collect($statements)->search(fn (string $sql): bool => str_contains($sql, 'from "websites"') || str_contains($sql, 'from `websites`'));
        $count = collect($statements)->search(fn (string $sql): bool => str_contains($sql, 'count(*)'));
        $this->assertNotFalse($lock, 'The site row is not read under lock.');
        $this->assertLessThan($count, $lock, 'The limit is counted before the site row is locked.');
        if (DB::getDriverName() !== 'sqlite') {
            $this->assertStringContainsString('for update', $statements[$lock]);
        }
    }

    public function test_updating_adds_a_version_and_an_archived_goal_is_refused(): void
    {
        $site = Website::factory()->create();
        $this->event($site);
        $id = app(CreateGoal::class)($site, $this->definition());

        $version = app(UpdateGoal::class)($site, $id, $this->definition(['name' => 'Thanks', 'type' => 'path', 'value' => '/thanks', 'threshold' => 2]));

        $this->assertSame(2, $version);
        $this->assertSame(['Thanks', 2], [DB::table('goals')->where('id', $id)->value('name'), (int) DB::table('goals')->where('id', $id)->value('current_version')]);
        $this->assertSame(['path', '/thanks', 2], [DB::table('goal_versions')->where('goal_id', $id)->where('version', 2)->value('type'), DB::table('goal_versions')->where('goal_id', $id)->where('version', 2)->value('value'), (int) DB::table('goal_versions')->where('goal_id', $id)->where('version', 2)->value('threshold')]);
        $this->assertTrue(app(Goals::class)->backfilling($id, 2));

        app(ArchiveGoal::class)($site, $id);
        $this->expectException(GoalArchived::class);
        app(UpdateGoal::class)($site, $id, $this->definition());
    }

    public function test_archiving_is_idempotent_and_keeps_the_first_date(): void
    {
        $site = Website::factory()->create();
        $id = app(CreateGoal::class)($site, $this->definition());

        $this->travelTo(now()->subDay());
        app(ArchiveGoal::class)($site, $id);
        $first = DB::table('goals')->where('id', $id)->value('archived_at');
        $this->travelBack();
        app(ArchiveGoal::class)($site, $id);

        $this->assertSame($first, DB::table('goals')->where('id', $id)->value('archived_at'));
        $this->assertDatabaseCount('goal_versions', 1);
    }

    public function test_a_goal_of_another_site_is_not_found(): void
    {
        $site = Website::factory()->create();
        $other = Website::factory()->create();
        $id = app(CreateGoal::class)($other, $this->definition());

        foreach ([fn () => app(UpdateGoal::class)($site, $id, $this->definition()), fn () => app(ArchiveGoal::class)($site, $id)] as $call) {
            try {
                $call();
                $this->fail('A goal of another site was reached.');
            } catch (RecordNotFoundException) {
                $this->assertNull(DB::table('goals')->where('id', $id)->value('archived_at'));
            }
        }
        $this->assertSame(1, (int) DB::table('goals')->where('id', $id)->value('current_version'));
    }
}
