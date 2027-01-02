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
use App\Models\Website;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A stored hit holds its site row until the commit, so that the site cannot be deleted under it: its event would be
 * left without a site and stop the aggregation. The site itself may come from the cache.
 */
class CollectionSiteLockMariaDbTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        if (! in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Row locks need MariaDB.');
        }
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        config(['database.connections.other' => DB::connection()->getConfig()]);
    }

    public function test_a_deletion_waits_for_the_hit_that_is_being_stored(): void
    {
        $site = Website::factory()->create(['first_collected_at' => now('UTC')]);
        $payload = ['v' => 1, 'site' => $site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => $site->domain, 'path' => '/', 'consent' => true];
        $this->withHeaders(['Origin' => 'https://'.$site->domain, 'User-Agent' => 'Mozilla/5.0 Firefox/140.0']);
        // The first hit fills the cache, so that the second one reads no site.
        $this->postJson('/api/collect', $payload)->assertNoContent();
        $other = DB::connection('other');
        $other->statement('SET SESSION innodb_lock_wait_timeout = 1');

        foreach ([$payload, [$payload, $payload]] as $body) {
            $blocked = null;
            $listening = true;
            DB::listen(function (QueryExecuted $query) use (&$blocked, &$listening, $other, $site): void {
                if (! $listening || $query->connectionName === 'other' || ! str_starts_with(strtolower($query->sql), 'insert into `events`')) {
                    return;
                }
                $listening = false;
                try {
                    $other->table('websites')->where('id', $site->id)->update(['deleting_at' => now('UTC')]);
                    $blocked = false;
                } catch (QueryException $exception) {
                    $blocked = str_contains($exception->getMessage(), 'Lock wait timeout');
                }
            });

            $this->postJson('/api/collect', $body)->assertNoContent();

            $this->assertTrue($blocked, 'The deletion went through while the event was not committed.');
        }
        $this->assertDatabaseCount('events', 4);
    }
}
