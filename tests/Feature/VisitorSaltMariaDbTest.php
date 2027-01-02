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
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The first visitors of a day arrive together. The transaction of one reads no salt, another commits it: a plain
 * second read keeps the snapshot of the first and sees nothing, and an empty salt would key every hash of the day.
 */
class VisitorSaltMariaDbTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        if (! in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Snapshot reads need MariaDB.');
        }
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        config(['database.connections.other' => DB::connection()->getConfig()]);
    }

    public function test_a_salt_committed_by_another_request_is_the_one_used(): void
    {
        $site = Website::factory()->create(['track_visitors' => true, 'timezone' => 'UTC']);
        $date = now('UTC')->toDateString();
        $salt = str_repeat('a', 64);
        $raced = false;
        DB::listen(function (QueryExecuted $query) use (&$raced, $date, $salt): void {
            if ($raced || $query->connectionName === 'other' || ! str_contains($query->sql, 'from `visitor_salts`')) {
                return;
            }
            $raced = true;
            DB::connection('other')->table('visitor_salts')->insert(['stat_date' => $date, 'salt' => $salt]);
        });

        $this->withHeaders(['Origin' => 'https://'.$site->domain, 'User-Agent' => 'Mozilla/5.0 Firefox/140.0'])
            ->postJson('/api/collect', ['v' => 1, 'site' => $site->public_id, 'type' => 'pageview', 'mode' => 'pageviews', 'host' => $site->domain, 'path' => '/', 'consent' => true])
            ->assertNoContent();

        $this->assertTrue($raced);
        $this->assertSame($salt, Cache::get('perysee.visitor-salt.'.$date));
        $this->assertSame(hash_hmac('sha256', $site->id.'|127.0.0.1|Mozilla/5.0 Firefox/140.0', $salt), DB::table('visitor_seen')->value('visitor_hash'));
    }
}
