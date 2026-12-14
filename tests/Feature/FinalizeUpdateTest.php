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

use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * The second half of an update, run by the new version: migrations, caches, then reopening. It runs here on a
 * temporary tree, so clearing the caches and leaving maintenance mode never touch the real instance.
 */
class FinalizeUpdateTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $steps = [];

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = $this->installationDirectory.'/live';
        mkdir($this->base.'/bootstrap/cache/phpunit', 0755, true);
        mkdir($this->base.'/storage/framework/views', 0755, true);
        $this->app->setBasePath($this->base);
        $this->app->useStoragePath($this->base.'/storage');
        config(['view.compiled' => $this->base.'/storage/framework/views']);
        file_put_contents($this->base.'/storage/framework/down', json_encode(['retry' => 60]));
        file_put_contents($this->app->getCachedConfigPath(), "<?php return ['perysee' => ['version' => '0.0.1']];");
        $this->app['env'] = 'production';
        Event::listen([MigrationsEnded::class, NoPendingMigrations::class], function (): void {
            $this->steps[] = 'migrate';
        });
    }

    private function fakeCacheCommands(int $exitCode = 0): void
    {
        Process::fake(function (PendingProcess $process) use ($exitCode) {
            $this->steps[] = implode(' ', array_slice($process->command, 2, 1))
                .(is_file($this->app->getCachedConfigPath()) ? ' (old cache still there)' : '')
                .(is_file($this->base.'/storage/framework/down') ? ' (in maintenance)' : ' (reopened)');

            return Process::result(errorOutput: $exitCode === 0 ? '' : 'Your configuration files are not serializable.', exitCode: $exitCode);
        });
    }

    public function test_the_caches_are_built_after_the_migrations_and_before_the_instance_reopens(): void
    {
        $this->fakeCacheCommands();

        $this->artisan('perysee:update:finalize --expect='.config('perysee.version'))
            ->expectsOutput('Building the framework caches')
            ->assertSuccessful();

        $this->assertSame(['migrate', 'config:cache (in maintenance)', 'view:cache (in maintenance)'], $this->steps);
        $this->assertFileDoesNotExist($this->base.'/storage/framework/down');
    }

    public function test_caches_that_cannot_be_built_never_fail_an_update_that_has_migrated(): void
    {
        $this->fakeCacheCommands(exitCode: 1);
        Log::spy();

        $this->artisan('perysee:update:finalize --expect='.config('perysee.version'))
            ->expectsOutputToContain('The framework caches could not be built (config:cache: Your configuration files are not serializable.)')
            ->assertSuccessful();

        $this->assertSame(['migrate', 'config:cache (in maintenance)'], $this->steps);
        $this->assertFileDoesNotExist($this->app->getCachedConfigPath());
        $this->assertFileDoesNotExist($this->base.'/storage/framework/down');
    }

    public function test_a_stale_cached_configuration_is_cleared_and_the_finalization_runs_again_in_a_new_process(): void
    {
        $ran = [];
        Process::fake(function (PendingProcess $process) use (&$ran) {
            $ran[] = array_slice($process->command, 1);

            return Process::result(output: 'finalized by the new process');
        });

        // An update started by a version that did not clear the caches: this process booted with the old configuration.
        $this->artisan('perysee:update:finalize --expect=99.0.0')
            ->expectsOutputToContain('stale cached configuration')
            ->assertSuccessful();

        $this->assertFileDoesNotExist($this->app->getCachedConfigPath());
        $this->assertSame([['artisan', 'perysee:update:finalize', '--expect=99.0.0', '--after-clearing', '--no-interaction']], $ran);
        $this->assertSame([], $this->steps, 'Nothing is migrated with the stale configuration.');
    }

    public function test_the_new_process_refuses_files_of_another_version_instead_of_starting_again(): void
    {
        Process::fake();

        $this->artisan('perysee:update:finalize --expect=99.0.0 --after-clearing')
            ->expectsOutputToContain('not 99.0.0')
            ->assertFailed();

        Process::assertNothingRan();
    }

    public function test_a_wrong_version_without_any_cached_configuration_is_refused_at_once(): void
    {
        unlink($this->app->getCachedConfigPath());
        Process::fake();

        $this->artisan('perysee:update:finalize --expect=99.0.0')->assertFailed();

        Process::assertNothingRan();
    }
}
