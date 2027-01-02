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

namespace App\Backups;

use App\Updates\Backup;
use App\Updates\CodeSwapper;
use App\Updates\InstanceLock;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Writes the whole instance into one versioned ZIP (ADR 023): the database with the tables of the modules, the
 * private files, the modules, the application key and the environment file. The archive is as sensitive as the
 * instance itself: only its owner can read it, and it is never written where the web server serves files.
 */
final class BackupArchive
{
    public const FORMAT = 1;

    public const MANIFEST = 'manifest.json';

    public function __construct(private readonly Backup $backup, private readonly InstanceLock $lock) {}

    /**
     * @param  ?string  $output  where to write the archive; under storage/app/private/updates/archives/ when null
     * @return array{path: string, left_out: list<string>} the archive, and the tables of the database that are not Perysee's
     */
    public function create(?string $output, string $dump = 'auto'): array
    {
        $mask = umask(0077);
        try {
            return $this->lock->run(fn (): array => $this->write($this->destination($output), $dump));
        } finally {
            umask($mask);
        }
    }

    private function destination(?string $output): string
    {
        if ($output === null) {
            $directory = $this->backup->root().'/archives';
            if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
                throw new BackupException('The folder of the archives cannot be created.');
            }
            $output = $directory.'/perysee-backup-'.now('UTC')->format('Ymd-His').'-v'.config('perysee.version').'.zip';
        }
        $directory = realpath(dirname($output));
        if ($directory === false || ! is_writable($directory)) {
            throw new BackupException('The folder of the archive does not exist or is not writable.');
        }
        foreach ([public_path(), storage_path('app/public')] as $served) {
            $served = realpath($served);
            if ($served !== false && str_starts_with($directory.'/', $served.'/')) {
                throw new BackupException('The archive holds secrets: it is never written where the web server serves files.');
            }
        }
        $private = realpath(storage_path('app/private'));
        if ($private !== false && str_starts_with($directory.'/', $private.'/') && ! str_starts_with($directory.'/', $private.'/updates/')) {
            throw new BackupException('storage/app/private is part of what is backed up: write the archive elsewhere, or in storage/app/private/updates/.');
        }
        $path = $directory.'/'.basename($output);
        if (file_exists($path) || is_link($path)) {
            throw new BackupException("{$path} already exists: choose another name.");
        }

        return $path;
    }

    private function write(string $output, string $dump): array
    {
        $work = $this->backup->root().'/work-'.bin2hex(random_bytes(4));
        $partial = $output.'.partial';
        try {
            if (! mkdir($work.'/files', 0700, true)) {
                throw new BackupException('The working folder cannot be created.');
            }
            // The migrations are read with the dump, so both describe the same schema.
            $migrations = DB::table('migrations')->orderBy('migration')->pluck('migration')->all();
            $modules = PeryseeTables::ofModules((string) config('perysee.modules_path'));
            $existing = array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name');
            $tables = array_values(array_intersect($existing, [...PeryseeTables::CORE, ...PeryseeTables::recorded($modules, $migrations)]));
            $database = $this->backup->dump($work, $dump, $tables);
            $key = (string) config('app.key');
            if (file_put_contents($work.'/application-key', $key) !== strlen($key)) {
                throw new BackupException('The application key cannot be written: check the free disk space.');
            }
            $environment = (string) config('perysee.environment_path');
            if (is_file($environment)) {
                if (! copy($environment, $work.'/env')) {
                    throw new BackupException('The environment file cannot be copied.');
                }
            }
            $modes = $this->collect($work.'/files');
            $files = [];
            foreach ($this->staged($work) as $name => $path) {
                $files[$name] = ['sha256' => (string) hash_file('sha256', $path), 'mode' => $modes[$name] ?? 0600];
            }
            $manifest = [
                'product' => 'perysee', 'format' => self::FORMAT, 'version' => (string) config('perysee.version'),
                'created_at' => now('UTC')->toIso8601String(),
                'database' => ['driver' => DB::getDriverName(), 'method' => $database['method'], 'file' => $database['file']],
                'migrations' => $migrations, 'tables' => $tables,
                // Left by a module whose folder was removed by hand: no code says what they created.
                'orphan_migrations' => array_values(array_diff($migrations, PeryseeTables::coreMigrations(), array_keys($modules))),
                'files' => $files,
            ];
            $this->zip($partial, $work, $manifest);
            chmod($partial, 0600);
            if (! rename($partial, $output)) {
                throw new BackupException('The archive cannot be written.');
            }

            return ['path' => $output, 'left_out' => array_values(array_diff($existing, $tables))];
        } finally {
            @unlink($partial);
            (new CodeSwapper)->remove($work);
        }
    }

    /**
     * Copies the private files and the modules into the working folder.
     *
     * @return array<string, int> the permissions of each copied file, by its name in the archive
     */
    private function collect(string $target): array
    {
        $modes = [];
        $trees = ['private' => [storage_path('app/private'), ['updates']]];
        // A module folder may be a link to a checkout: its files are what the instance runs.
        foreach (glob(rtrim((string) config('perysee.modules_path'), '/').'/*', GLOB_ONLYDIR) ?: [] as $module) {
            $trees['modules/'.basename($module)] = [(string) realpath($module), []];
        }
        foreach ($trees as $prefix => [$source, $excluded]) {
            if (! is_dir($source)) {
                continue;
            }
            $this->backup->copyTree($source, $target.'/'.$prefix, $excluded);
            foreach ($this->staged($target.'/'.$prefix) as $name => $copy) {
                $modes['files/'.$prefix.'/'.$name] = fileperms($source.'/'.$name) & 0777;
            }
        }

        return $modes;
    }

    /** @return array<string, string> every file under a folder: relative name => path */
    private function staged(string $folder): array
    {
        $files = [];
        if (is_dir($folder)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
                $files[substr($file->getPathname(), strlen($folder) + 1)] = $file->getPathname();
            }
        }
        ksort($files);

        return $files;
    }

    /** @param  array{files: array<string, array{sha256: string, mode: int}>}&array<string, mixed>  $manifest */
    private function zip(string $path, string $work, array $manifest): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new BackupException('The archive cannot be written.');
        }
        $zip->addFromString(self::MANIFEST, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        foreach (array_keys($manifest['files']) as $name) {
            $zip->addFile($work.'/'.$name, $name);
            if (str_ends_with($name, '.gz')) {
                $zip->setCompressionName($name, ZipArchive::CM_STORE);
            }
        }
        if (! $zip->close()) {
            throw new BackupException('The archive cannot be written: check the free disk space.');
        }
    }
}
