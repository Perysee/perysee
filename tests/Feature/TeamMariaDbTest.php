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

use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TeamMariaDbTest extends TestCase
{
    use DatabaseMigrations;

    /** @var list<Process> */
    private array $children = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires the dedicated MariaDB test database.');
        }
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'mariadb' && DB::transactionLevel()) {
            DB::rollBack();
        }
        foreach ($this->children as $child) {
            $child->stop(0, 9);
        }
        $this->children = [];
        parent::tearDown();
    }

    public function test_two_owners_demoting_each_other_at_once_leave_exactly_one_owner(): void
    {
        $site = Website::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $site->members()->attach([$first->id => ['role' => 'owner'], $second->id => ['role' => 'owner']]);
        DB::beginTransaction();
        DB::table('websites')->where('id', $site->id)->lockForUpdate()->first();
        $this->request($site, $first, $second, 'viewer');
        $this->request($site, $second, $first, 'viewer');
        // Both requests passed their authorization check and wait for the lock of the site.
        $this->waitForLockWaits(2);
        DB::commit();

        // The winner demotes the other owner, who is no longer allowed to change the team once they hold the lock.
        $this->assertSame([302, 403], $this->statuses());
        $this->assertSame(1, $site->members()->wherePivot('role', 'owner')->count());
    }

    public function test_an_owner_demoted_while_waiting_for_the_lock_cannot_promote_a_member(): void
    {
        $site = Website::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $viewer = User::factory()->create();
        $site->members()->attach([$first->id => ['role' => 'owner'], $second->id => ['role' => 'owner'], $viewer->id => ['role' => 'viewer']]);
        DB::beginTransaction();
        DB::table('websites')->where('id', $site->id)->lockForUpdate()->first();
        // Not committed yet: the request below still reads the second member as an owner when it is authorized.
        $site->members()->updateExistingPivot($second->id, ['role' => 'viewer']);
        $this->request($site, $second, $viewer, 'owner');
        $this->waitForLockWaits(1);
        DB::commit();

        $this->assertSame([403], $this->statuses());
        $this->assertSame('viewer', $site->members()->whereKey($viewer->id)->first()->pivot->role);
    }

    private function request(Website $site, User $actor, User $target, string $role): void
    {
        $index = count($this->children);
        $child = new Process([PHP_BINARY, base_path('tests/Support/demote-owner-child.php'), (string) $site->id, (string) $actor->id, (string) $target->id, $this->installationDirectory.'/child'.$index, $role], base_path());
        $child->start();
        $this->children[] = $child;
    }

    /**
     * Waits until $count children are blocked on the lock of the site row, rather than for a fixed delay: the lock is
     * taken after the authorization check, so a child seen there has passed it. The process list shows the
     * connections of the same database user without the PROCESS privilege.
     */
    private function waitForLockWaits(int $count): void
    {
        $deadline = microtime(true) + 20;
        do {
            $waiting = (int) DB::scalar("select count(*) from information_schema.processlist where id <> connection_id() and info like '%from `websites`%for update%'");
            if ($waiting >= $count) {
                return;
            }
            foreach ($this->children as $child) {
                $this->assertTrue($child->isRunning(), 'A child ended before waiting for the lock: '.$child->getOutput().$child->getErrorOutput());
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        $this->fail("{$waiting} of {$count} children wait for the lock after 20 seconds.");
    }

    /** @return list<int> */
    private function statuses(): array
    {
        $statuses = [];
        foreach ($this->children as $child) {
            $child->wait();
            $this->assertStringContainsString("READY\n", $child->getOutput(), $child->getErrorOutput());
            $statuses[] = json_decode(explode("READY\n", $child->getOutput(), 2)[1], true, flags: JSON_THROW_ON_ERROR)['status'];
        }
        sort($statuses);

        return $statuses;
    }
}
