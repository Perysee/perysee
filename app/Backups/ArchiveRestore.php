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

use App\Installation\DatabaseVersion;
use App\Installation\EnvironmentFile;
use App\Support\FrameworkCaches;
use App\Support\ProcessEnvironment;
use App\Updates\Backup;
use App\Updates\CodeSwapper;
use App\Updates\Dump\CompleteDump;
use App\Updates\InstanceLock;
use App\Updates\Version;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDOException;
use Throwable;
use ZipArchive;

/**
 * Replaces this instance by a backup archive (ADR 023). Everything is verified before anything changes: the
 * checksums, the version and schema of the archive, the database server and the application key. Then, in
 * maintenance mode, every table is dropped, the dump imported, the files replaced and the migrations run. A failure
 * after that point leaves the instance in maintenance mode.
 */
final class ArchiveRestore
{
    private const ENTRY = '#^(database\.sql(\.gz)?|application-key|env|files/(private|modules)/[^\\\\\x00]+)$#D';

    public function __construct(
        private readonly Backup $backup,
        private readonly InstanceLock $lock,
        private readonly EnvironmentFile $environment,
        private readonly FrameworkCaches $caches,
    ) {}

    /**
     * @param  Closure(array{version: string, created_at: string}): bool  $confirm  asked once the archive is verified
     * @param  Closure(string): void  $log
     * @return bool false when the operator declined
     */
    public function run(string $archive, Closure $confirm, Closure $log): bool
    {
        return $this->lock->run(function () use ($archive, $confirm, $log): bool {
            $work = $this->backup->root().'/work-'.bin2hex(random_bytes(4));
            try {
                $log('Verifying the archive');
                $manifest = $this->verify($archive, $work);
                $plan = $this->plan($manifest, $work);
                if (! $confirm($manifest)) {
                    return false;
                }
                $this->apply($manifest, $plan, $work, (string) realpath($archive), $log);

                return true;
            } finally {
                (new CodeSwapper)->remove($work);
            }
        });
    }

    /** @return array<string, mixed> the manifest, once the archive is unpacked in $work and proven usable */
    private function verify(string $archive, string $work): array
    {
        $zip = new ZipArchive;
        if (! is_file($archive) || $zip->open($archive, ZipArchive::RDONLY) !== true) {
            throw new BackupException('This file is not a Perysee backup, or it cannot be read.');
        }
        try {
            $manifest = json_decode((string) $zip->getFromName(BackupArchive::MANIFEST), true);
            if (! is_array($manifest) || ($manifest['product'] ?? null) !== 'perysee' || ! is_array($manifest['files'] ?? null)
                || ! is_array($manifest['migrations'] ?? null) || ! is_array($manifest['tables'] ?? null) || ! is_array($manifest['orphan_migrations'] ?? null) || ! isset($manifest['version'], $manifest['created_at'], $manifest['database']['file'], $manifest['files']['application-key'], $manifest['files'][$manifest['database']['file']])) {
                throw new BackupException('This file is not a Perysee backup.');
            }
            if (($manifest['format'] ?? null) !== BackupArchive::FORMAT || Version::isNewer((string) $manifest['version'], (string) config('perysee.version'))) {
                throw new BackupException("This archive was made by a newer Perysee ({$manifest['version']}); this instance runs ".config('perysee.version').'. Update it first.');
            }
            foreach (array_keys($manifest['files']) as $name) {
                if (preg_match(self::ENTRY, (string) $name) !== 1 || array_intersect(explode('/', (string) $name), ['', '.', '..']) !== []) {
                    throw new BackupException('The archive holds an unsafe path; it is refused.');
                }
            }
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);
                if ($name !== BackupArchive::MANIFEST && ! isset($manifest['files'][$name])) {
                    throw new BackupException('The archive holds a file that is not listed in its manifest; it is refused.');
                }
            }
            $this->assertKnownSchema($manifest);
            $this->assertDatabase($manifest);
            foreach ($manifest['files'] as $name => $file) {
                $this->unpack($zip, (string) $name, $work.'/'.$name, (string) ($file['sha256'] ?? ''));
            }
        } finally {
            $zip->close();
        }
        $this->assertKeyCanFollow((string) file_get_contents($work.'/application-key'));
        if (! CompleteDump::ends($work.'/'.$manifest['database']['file'])) {
            throw new BackupException('The database dump of the archive is incomplete; nothing was changed.');
        }

        return $manifest;
    }

    private function unpack(ZipArchive $zip, string $name, string $target, string $sha256): void
    {
        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0700, true);
        }
        $input = $zip->getStream($name);
        $output = $input === false ? false : fopen($target, 'xb');
        if ($input === false || $output === false) {
            throw new BackupException("The checksum of {$name} cannot be verified: the file is missing or unreadable.");
        }
        chmod($target, 0600);
        $complete = stream_copy_to_stream($input, $output) !== false;
        fclose($input);
        fclose($output);
        if (! $complete || ! hash_equals($sha256, (string) hash_file('sha256', $target))) {
            throw new BackupException("The checksum of {$name} does not match: the archive is damaged or was altered.");
        }
    }

    /** @param  array<string, mixed>  $manifest */
    private function assertKnownSchema(array $manifest): void
    {
        $known = [...PeryseeTables::coreMigrations(), ...$manifest['orphan_migrations']];
        foreach (array_keys($manifest['files']) as $name) {
            if (preg_match('#^files/modules/[^/]+/database/migrations/([^/]+)\.php$#D', (string) $name, $match) === 1) {
                $known[] = $match[1];
            }
        }
        $unknown = array_diff($manifest['migrations'], $known);
        if ($unknown !== []) {
            throw new BackupException('The archive has a newer schema than this instance (unknown migrations: '.implode(', ', $unknown).'). Update it first.');
        }
    }

    /**
     * Which tables the restore may drop: those this instance created, as its recorded migrations and the module
     * code (its own and the archive's) say. Another application may share the database: its tables stay, and a
     * name the archive needs and this instance did not create stops the restore.
     *
     * @param  array<string, mixed>  $manifest
     * @return array{drop: list<string>, own: list<string>, recorded: list<string>}
     */
    private function plan(array $manifest, string $work): array
    {
        // Left by a restore that failed after it began: what it was replacing is still this instance's.
        $pending = is_file($this->journal()) ? (array) json_decode((string) file_get_contents($this->journal()), true) : [];
        // The journal alone then: the migrations table may already hold what that restore imported.
        $recorded = $pending['recorded']
            ?? (Schema::hasTable('migrations') && Schema::hasColumn('migrations', 'migration') ? DB::table('migrations')->pluck('migration')->all() : []);
        $modules = PeryseeTables::ofModules($work.'/files/modules');
        foreach (PeryseeTables::ofModules((string) config('perysee.modules_path')) as $migration => $tables) {
            $modules[$migration] = array_values(array_unique([...($modules[$migration] ?? []), ...$tables]));
        }
        $owned = [
            ...(in_array(PeryseeTables::MARKER, $recorded, true) ? PeryseeTables::CORE : []),
            ...PeryseeTables::recorded($modules, $recorded),
            ...($pending['tables'] ?? []),
        ];
        $existing = array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name');
        $taken = array_diff(array_intersect($manifest['tables'], $existing), $owned);
        if ($taken !== []) {
            throw new BackupException('This database holds tables that this instance did not create and that the archive would overwrite: '.implode(', ', $taken).'. Nothing was changed.');
        }
        $drop = array_values(array_intersect($existing, $owned));

        return ['drop' => $drop, 'own' => array_values(array_unique([...$drop, ...$manifest['tables']])), 'recorded' => $recorded];
    }

    private function journal(): string
    {
        return $this->backup->root().'/restore-pending.json';
    }

    /** @param  array<string, mixed>  $manifest */
    private function assertDatabase(array $manifest): void
    {
        $driver = DB::getDriverName();
        if (($driver === 'sqlite') !== (($manifest['database']['driver'] ?? '') === 'sqlite')) {
            throw new BackupException('The archive was made from another kind of database than this one.');
        }
        if ($driver !== 'sqlite') {
            $version = (string) DB::selectOne('SELECT VERSION() AS version')->version;
            if (! DatabaseVersion::supports($version)) {
                throw new BackupException("This server runs {$version}. ".DatabaseVersion::requirement());
            }
        }
    }

    private function assertKeyCanFollow(string $key): void
    {
        if ($key === '') {
            throw new BackupException('This file is not a Perysee backup: it holds no application key.');
        }
        // A variable of the real environment (Docker) wins over the .env file: it has to be changed by hand.
        if ($key !== (string) config('app.key') && ProcessEnvironment::has('APP_KEY')) {
            throw new BackupException('This archive uses another application key, and APP_KEY is set by the environment of this instance (Docker). Set APP_KEY to the content of the "application-key" file of the archive (in the .env next to compose.yaml, then `docker compose up -d`) and restore again. Nothing was changed.');
        }
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  array{drop: list<string>, own: list<string>, recorded: list<string>}  $plan
     * @param  string  $archive  never removed, wherever it is
     * @param  Closure(string): void  $log
     */
    private function apply(array $manifest, array $plan, string $work, string $archive, Closure $log): void
    {
        $wasDown = app()->isDownForMaintenance();
        if (! $wasDown) {
            Artisan::call('down', ['--retry' => 60, '--render' => 'errors::503']);
        }
        $mask = umask(0022);
        try {
            $log('Removing the tables of this instance');
            if (file_put_contents($this->journal(), json_encode(['tables' => $plan['own'], 'recorded' => $plan['recorded']], JSON_THROW_ON_ERROR)) === false) {
                throw new BackupException('The restore cannot write its journal.');
            }
            Schema::disableForeignKeyConstraints();
            foreach ($plan['drop'] as $table) {
                Schema::drop($table);
            }
            Schema::enableForeignKeyConstraints();
            $log('Importing the database');
            $this->import($work.'/'.$manifest['database']['file']);
            // A module removed by hand left these rows. Where its tables are not, forget them, so it installs again.
            DB::table('migrations')->whereIn('migration', array_diff($manifest['orphan_migrations'], $plan['recorded']))->delete();
            $log('Restoring the private files and the modules');
            $this->replace(storage_path('app/private'), $work.'/files/private', $manifest['files'], 'files/private/', 0700, ['updates', '.gitignore'], $archive);
            $this->replace(rtrim((string) config('perysee.modules_path'), '/'), $work.'/files/modules', $manifest['files'], 'files/modules/', 0755, ['.gitignore'], $archive);
            $this->adoptKey((string) file_get_contents($work.'/application-key'), $log);
            $log('Applying migrations');
            if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new BackupException('The migrations failed; run `php artisan migrate --force` to see why.');
            }
            Artisan::call('optimize:clear');
            $this->caches->warm($log);
            @unlink($this->journal());
        } catch (Throwable $failure) {
            report($failure instanceof BackupException ? $failure : new BackupException('Restore failed: '.$failure::class));
            $reason = $failure instanceof BackupException ? $failure->getMessage() : 'Unexpected error: '.$failure->getMessage();

            throw new BackupException("{$reason}\nThe instance stays in maintenance mode, partly restored: fix the cause, restore again, then run `php artisan up`.", 0, $failure);
        } finally {
            umask($mask);
        }
        if (! $wasDown) {
            Artisan::call('up');
        }
    }

    /** Sends the dump statement by statement. An error names its place, never the statement, which holds data. */
    private function import(string $dump): void
    {
        $stream = gzopen($dump, 'rb');
        if ($stream === false) {
            throw new BackupException('The database dump cannot be read.');
        }
        $pdo = DB::connection()->getPdo();
        $number = 0;
        try {
            foreach (SqlStatements::read($stream) as $statement) {
                $number++;
                $pdo->exec($statement);
            }
        } catch (PDOException $exception) {
            throw new BackupException("The database import failed at statement {$number} (SQLSTATE {$exception->getCode()}, error ".($exception->errorInfo[1] ?? '?').').');
        } finally {
            gzclose($stream);
            // The dump changes settings of the session; SQLite only lives in its connection (tests).
            if (DB::getDriverName() !== 'sqlite') {
                DB::reconnect();
            }
        }
    }

    /**
     * Makes a folder hold what the archive holds, with the permissions the files had.
     *
     * @param  array<string, array{sha256: string, mode: int}>  $files
     * @param  list<string>  $kept  entries of the folder that stay as they are
     * @param  string  $archive  the archive being restored, left in place
     */
    private function replace(string $folder, string $source, array $files, string $prefix, int $directoryMode, array $kept, string $archive): void
    {
        if (! is_dir($folder) && ! mkdir($folder, $directoryMode, true)) {
            throw new BackupException("{$folder} cannot be created.");
        }
        $folder = (string) realpath($folder);
        foreach (array_diff(scandir($folder) ?: [], ['.', '..'], $kept) as $name) {
            $this->removeExcept($folder.'/'.$name, $archive);
        }
        foreach ($files as $name => $file) {
            if (! str_starts_with($name, $prefix)) {
                continue;
            }
            $relative = substr($name, strlen($prefix));
            if (in_array(explode('/', $relative)[0], $kept, true)) {
                continue;
            }
            $target = $folder.'/'.$relative;
            if ($target === $archive) {
                continue;
            }
            if (! is_dir(dirname($target))) {
                mkdir(dirname($target), $directoryMode, true);
            }
            if (! copy($source.'/'.$relative, $target)) {
                throw new BackupException("{$target} cannot be written.");
            }
            chmod($target, ((int) ($file['mode'] ?? 0600) & 0777) | 0600);
        }
    }

    private function removeExcept(string $path, string $kept): void
    {
        if ($path === $kept) {
            return;
        }
        if (is_dir($path) && ! is_link($path) && str_starts_with($kept, $path.'/')) {
            foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $name) {
                $this->removeExcept($path.'/'.$name, $kept);
            }

            return;
        }
        (new CodeSwapper)->remove($path);
    }

    /** What was encrypted or signed on the source instance is only readable with its key. */
    private function adoptKey(string $key, Closure $log): void
    {
        if ($key === (string) config('app.key')) {
            return;
        }
        $log('Writing the application key of the archive to the environment file');
        $this->environment->write(['APP_KEY' => $key]);
        config(['app.key' => $key]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        $this->caches->clear();
    }
}
