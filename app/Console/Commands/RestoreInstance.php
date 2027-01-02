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

declare(strict_types=1);

namespace App\Console\Commands;

use App\Backups\ArchiveRestore;
use App\Backups\BackupException;
use App\Updates\UpdateException;
use Illuminate\Console\Command;

class RestoreInstance extends Command
{
    protected $signature = 'perysee:restore
        {archive : An archive made by perysee:backup. Restore your own only: it brings module code with it}
        {--yes : Do not ask for confirmation}';

    protected $description = 'Replace this instance by a backup archive: database, private files, modules and application key';

    public function handle(ArchiveRestore $restore): int
    {
        try {
            $done = $restore->run((string) $this->argument('archive'), function (array $manifest): bool {
                $this->line("Backup of Perysee {$manifest['version']} made on {$manifest['created_at']}.");
                if ($this->option('yes')) {
                    return true;
                }
                if (! $this->input->isInteractive()) {
                    $this->error('A restore replaces the data of this instance: pass --yes to confirm it.');

                    return false;
                }

                return $this->confirm('Replace the database and the private files of this instance with this backup?', false);
            }, fn (string $line) => $this->line($line));
        } catch (BackupException|UpdateException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        if (! $done) {
            $this->line('Nothing was changed.');

            return self::FAILURE;
        }
        $this->info('The backup is restored.');

        return self::SUCCESS;
    }
}
