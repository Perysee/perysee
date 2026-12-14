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

use App\Support\FrameworkCaches;
use App\Updates\Backup;
use App\Updates\CodeSwapper;
use App\Updates\UpdateException;
use App\Updates\UpdateStatus;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class RollbackUpdate extends Command
{
    protected $signature = 'perysee:update:rollback {--up : Reopen the instance afterwards (only once the database matches the restored version)} {--yes : Do not ask for confirmation}';

    protected $description = 'Put back the application files replaced by the last update';

    public function handle(Backup $backup, CodeSwapper $swapper, UpdateStatus $status, FrameworkCaches $caches): int
    {
        $folder = $backup->latestWithPreviousVersion();
        if ($folder === null) {
            $this->error('There is no previous version to restore.');

            return self::FAILURE;
        }
        $this->line("Previous files: {$folder}/previous");
        $this->warn('Only the files are restored. If the update applied migrations, restore the database dump from the same folder first (see DEVELOPMENT.md): never use migrate:rollback.');
        if (! $this->option('yes') && $this->input->isInteractive() && ! $this->confirm('Restore the previous version?', false)) {
            return self::FAILURE;
        }
        // warm() runs below in this process, after the restored files are on disk: what it needs is loaded now.
        $caches->preload();
        try {
            $swapper->rollback(base_path(), $folder.'/previous');
        } catch (UpdateException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        // The caches describe the version that wrote them: removed with plain PHP first (a package list of the newer
        // version could keep the restored one from starting), then cleared and built again by the restored code.
        foreach ($caches->clear() as $path) {
            $this->warn("Delete {$path} by hand: it belongs to the version that was removed.");
        }
        $this->artisanProcess(['optimize:clear']);
        $caches->warm(fn (string $line) => $this->warn($line));
        if ($this->option('up')) {
            $this->artisanProcess(['up']);
        }
        $status->put('rolled_back', ['step' => null, 'finished_at' => now('UTC')->toIso8601String(), 'message' => 'The previous files were restored.']);
        $this->info('The previous files are back.'.($this->option('up') ? '' : ' The instance is still in maintenance mode if it was: run `php artisan up` once the database is consistent.'));

        return self::SUCCESS;
    }

    /** @param  list<string>  $arguments */
    private function artisanProcess(array $arguments): void
    {
        (new Process([PHP_BINARY, base_path('artisan'), ...$arguments, '--no-interaction'], base_path()))->run();
    }
}
