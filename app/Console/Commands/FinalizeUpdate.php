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

namespace App\Console\Commands;

use App\Analytics\Continuity\ContinuityLog;
use App\Analytics\InstanceHealth;
use App\Support\FrameworkCaches;
use App\Updates\Version;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

class FinalizeUpdate extends Command
{
    protected $signature = 'perysee:update:finalize {--expect= : The version these files must be} {--after-clearing : Internal: run again after clearing a stale cached configuration}';

    protected $description = 'Second half of an update, run by the new version in a fresh process: migrations, caches, reopening';

    protected $hidden = true;

    public function handle(): int
    {
        $expected = (string) $this->option('expect');
        if ($expected === '' || Version::normalize($expected) !== Version::normalize((string) config('perysee.version'))) {
            if ($expected !== '' && ! $this->option('after-clearing') && is_file($this->laravel->getCachedConfigPath())) {
                return $this->againWithoutCaches($expected);
            }
            $this->error('These files are version '.config('perysee.version').', not '.$expected.'.');

            return self::FAILURE;
        }
        $this->line('Applying migrations');
        if (Artisan::call('migrate', ['--force' => true]) !== 0) {
            $this->error('Migrations failed: '.trim(Artisan::output()));

            return self::FAILURE;
        }
        $this->noteVersions();
        Artisan::call('optimize:clear');
        DB::table('analytics_state')->count();
        $this->buildCaches();
        $this->line('Reopening the instance');
        Artisan::call('up');

        return self::SUCCESS;
    }

    /**
     * An update started by a version that did not clear the framework caches after the swap (before ADR 014): this
     * process booted with the configuration of the previous version, which still names the old version. The caches
     * are removed and the finalization starts again in a new process, which reads the new files; it never retries.
     */
    private function againWithoutCaches(string $expected): int
    {
        $this->warn('A stale cached configuration was found (version '.config('perysee.version').'): clearing the framework caches and starting again.');
        $left = app(FrameworkCaches::class)->clear();
        if ($left !== []) {
            $this->error('The framework caches could not be removed: '.implode(', ', $left).'.');

            return self::FAILURE;
        }
        $result = Process::path($this->laravel->basePath())->timeout(1800)->run(
            [PHP_BINARY, 'artisan', 'perysee:update:finalize', '--expect='.$expected, '--after-clearing', '--no-interaction'],
            fn (string $type, string $buffer) => $this->output->write($buffer),
        );

        return $result->exitCode() ?? self::FAILURE;
    }

    /**
     * Caches the configuration and the views of the new version (production only). Like the continuity note, a
     * failure never fails the update: the instance then runs without the caches, as before this step existed.
     */
    private function buildCaches(): void
    {
        $this->line('Building the framework caches');
        try {
            app(FrameworkCaches::class)->warm(fn (string $line) => $this->warn($line));
        } catch (\Throwable $exception) {
            report($exception);
            $this->warn('The framework caches could not be built; the instance runs without them.');
        }
    }

    /**
     * Leaves a note in the continuity log when the Core or the tracker is not the version seen at the previous update,
     * then remembers the current ones. The first run only remembers: the version before it is not known. A failure
     * here never fails the update, which has already migrated the database.
     */
    private function noteVersions(): void
    {
        try {
            $health = app(InstanceHealth::class);
            $log = app(ContinuityLog::class);
            $today = now('UTC')->toDateString();
            DB::transaction(function () use ($health, $log, $today): void {
                foreach (['core_version' => ['last_seen_version', (string) config('perysee.version')], 'tracker_version' => ['last_seen_tracker_version', (string) config('perysee.tracker_version')]] as $kind => [$state, $current]) {
                    $seen = $health->get($state);
                    if ($seen === $current) {
                        continue;
                    }
                    if (is_string($seen) && Version::normalize($seen) !== Version::normalize($current)) {
                        $log->noteOnce($kind, null, 'all', $today, ['from' => $seen, 'to' => $current]);
                    }
                    $health->put($state, $current);
                }
            });
        } catch (\Throwable $exception) {
            report($exception);
            $this->warn('The continuity log could not be updated; the update itself is complete.');
        }
    }
}
