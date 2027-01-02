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
use App\Support\ProcessEnvironment;
use App\Updates\Dump\NativeDump;
use App\Updates\Dump\PhpDump;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

/**
 * Backs an instance up, changes it, restores it and compares. No test transaction: a restore drops and creates
 * tables, which MariaDB commits on the spot.
 */
class BackupRestoreTest extends TestCase
{
    private const KEY = 'base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=';

    private const OTHER_KEY = 'base64:Hx4dHBsaGRgXFhUUExIREA8ODQwLCgkIBwYFBAMCAQA=';

    /** @var list<string> */
    private array $environmentNames;

    protected function setUp(): void
    {
        parent::setUp();
        $this->environmentNames = ProcessEnvironment::names();
        ProcessEnvironment::remember([]);
        $this->app->useStoragePath($this->installationDirectory.'/storage');
        mkdir(storage_path('app/private'), 0700, true);
        mkdir(storage_path('framework/views'), 0700, true);
        config(['perysee.modules_path' => storage_path('app/modules')]);
        file_put_contents($this->installationDirectory.'/.env', 'APP_KEY="'.self::KEY."\"\nDB_PASSWORD=\"kept-on-this-server\"\n");
        $this->artisan('migrate:fresh')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        ProcessEnvironment::remember($this->environmentNames);
        // The next test class migrates again: this one commits what it writes.
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    private function archive(string $dump = 'php'): string
    {
        $path = $this->installationDirectory.'/backup-'.bin2hex(random_bytes(3)).'.zip';
        $code = Artisan::call('perysee:backup', ['--output' => $path, '--dump' => $dump]);
        $this->assertSame(0, $code, Artisan::output());

        return $path;
    }

    private function restore(string $archive, array $options = ['--yes' => true]): array
    {
        $code = Artisan::call('perysee:restore', ['archive' => $archive, '--no-interaction' => true] + $options);

        return [$code, Artisan::output()];
    }

    /** A module with its files and its own table, as an installed module has. */
    private function installModule(): void
    {
        $path = config('perysee.modules_path').'/notes/database/migrations';
        mkdir($path, 0755, true);
        file_put_contents($path.'/2026_01_01_000000_notes_create_table.php', <<<'PHP'
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create('module_notes', function (Blueprint $table): void {
                    $table->id();
                    $table->string('body');
                });
            }
        };
        PHP);
        app('migrator')->run([$path]);
        DB::table('module_notes')->insert(['body' => "a note; with 'quotes' \\ and\nlines"]);
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        $tables = array_map(fn (array $table): string => $table['name'], Schema::getTables(Schema::getCurrentSchemaName()));
        sort($tables);
        $rows = [];
        foreach ($tables as $table) {
            $rows[$table] = DB::table($table)->get()->map(fn (object $row): string => json_encode((array) $row, JSON_INVALID_UTF8_SUBSTITUTE))->sort()->values()->all();
        }
        // Migrating again after the restore numbers its batch and row anew: only the names matter.
        $rows['migrations'] = DB::table('migrations')->orderBy('migration')->pluck('migration')->all();

        return $rows;
    }

    /** @return array<string, array{0: string}> */
    public static function dumpMethods(): array
    {
        return ['PHP dump' => ['php'], 'native dump' => ['native']];
    }

    #[DataProvider('dumpMethods')]
    public function test_a_restore_brings_back_the_database_the_module_tables_and_the_private_files(string $dump): void
    {
        if ($dump === 'native' && ! (new NativeDump)->available()) {
            $this->markTestSkipped('No MariaDB client tool on this machine, or not a MariaDB connection.');
        }
        User::factory()->create(['email' => 'owner@example.com']);
        Website::factory()->create(['name' => "Quote's \"site\"; \\ end"]);
        $this->installModule();
        DB::table('analytics_state')->insert(['name' => 'secret', 'value' => json_encode(Crypt::encryptString('smtp password')), 'updated_at' => now('UTC')]);
        mkdir(storage_path('app/private/reports'), 0700);
        file_put_contents(storage_path('app/private/reports/r.csv'), 'a,b');
        chmod(storage_path('app/private/reports/r.csv'), 0640);
        // An archive of an older schema: the restore migrates it to the installed one.
        $this->artisan('migrate:rollback', ['--step' => 1, '--path' => 'database/migrations'])->assertSuccessful();
        $older = $this->snapshot();

        $archive = $this->archive($dump);

        $this->artisan('migrate')->assertSuccessful();
        $migrated = $this->snapshot()['migrations'];
        DB::table('websites')->delete();
        DB::table('module_notes')->insert(['body' => 'written after the backup']);
        Schema::create('left_over', fn ($table) => $table->id());
        file_put_contents(storage_path('app/private/reports/r.csv'), 'changed');
        file_put_contents(storage_path('app/private/after.txt'), 'after');
        File::deleteDirectory(config('perysee.modules_path').'/notes');

        [$code, $output] = $this->restore($archive);

        $this->assertSame(0, $code, $output);
        $restored = $this->snapshot();
        $this->assertSame($migrated, $restored['migrations']);
        $this->assertArrayNotHasKey('left_over', $restored);
        $this->assertSame("Quote's \"site\"; \\ end", Website::query()->sole()->name);
        $this->assertSame($older['module_notes'], $restored['module_notes']);
        $this->assertSame($older['users'], $restored['users']);
        $this->assertSame('smtp password', Crypt::decryptString(json_decode((string) DB::table('analytics_state')->where('name', 'secret')->value('value'))));
        $this->assertSame('a,b', file_get_contents(storage_path('app/private/reports/r.csv')));
        $this->assertSame(0640, fileperms(storage_path('app/private/reports/r.csv')) & 0777);
        $this->assertFileDoesNotExist(storage_path('app/private/after.txt'));
        $this->assertFileExists(config('perysee.modules_path').'/notes/database/migrations/2026_01_01_000000_notes_create_table.php');
        $this->assertFalse($this->app->isDownForMaintenance());
    }

    public function test_the_php_dump_reads_every_table_at_the_same_instant_and_keeps_every_digit(): void
    {
        Schema::create('measures', fn ($table) => $table->double('value'));
        // As a literal: a bound float is sent with 14 digits.
        DB::statement('INSERT INTO measures (value) VALUES (0.30000000000000004)');
        $levels = [];
        DB::listen(function ($query) use (&$levels): void {
            if (str_starts_with($query->sql, 'SELECT * FROM')) {
                $levels[] = DB::transactionLevel();
            }
        });
        $path = $this->installationDirectory.'/dump.sql';

        (new PhpDump)->dump($path);

        $this->assertNotSame([], $levels);
        $this->assertGreaterThan(0, min($levels));
        $this->assertStringContainsString('(0.30000000000000004)', (string) file_get_contents($path));
    }

    public function test_the_archive_says_what_it_holds_and_only_its_owner_can_read_it(): void
    {
        $this->installModule();

        $path = $this->archive();

        $this->assertSame(0600, fileperms($path) & 0777);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::RDONLY));
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $this->assertSame(config('perysee.version'), $manifest['version']);
        $this->assertContains('2026_01_01_000000_notes_create_table', $manifest['migrations']);
        $this->assertSame(self::KEY, $zip->getFromName('application-key'));
        $this->assertStringContainsString('kept-on-this-server', (string) $zip->getFromName('env'));
        foreach ($manifest['files'] as $name => $file) {
            $this->assertSame($file['sha256'], hash('sha256', (string) $zip->getFromName($name)), $name);
        }
        $this->assertSame($zip->numFiles, count($manifest['files']) + 1);
        $output = Artisan::output();
        $this->assertStringNotContainsString(self::KEY, $output);
        $this->assertStringNotContainsString('kept-on-this-server', $output);
        $this->assertSame([], glob(storage_path('app/private/updates/work-*')) ?: []);
    }

    public function test_the_default_place_is_private_and_the_web_root_is_refused(): void
    {
        $this->artisan('perysee:backup', ['--dump' => 'php'])->assertSuccessful();

        $archives = glob(storage_path('app/private/updates/archives/*.zip')) ?: [];
        $this->assertCount(1, $archives);
        $this->assertSame(0600, fileperms($archives[0]) & 0777);
        foreach ([public_path('backup.zip'), storage_path('app/public/backup.zip'), public_path('../public/backup.zip')] as $refused) {
            $this->artisan('perysee:backup', ['--dump' => 'php', '--output' => $refused])->assertFailed();
            $this->assertFileDoesNotExist($refused);
        }
        $this->artisan('perysee:backup', ['--dump' => 'php', '--output' => $archives[0]])->assertFailed();
    }

    public function test_a_restore_without_a_confirmation_changes_nothing(): void
    {
        Website::factory()->create();
        $archive = $this->archive();
        DB::table('websites')->delete();

        [$code, $output] = $this->restore($archive, []);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('--yes', $output);
        $this->assertSame(0, Website::query()->count());

        $this->artisan('perysee:restore', ['archive' => $archive])
            ->expectsConfirmation('Replace the database and the private files of this instance with this backup?', 'no')
            ->assertFailed();
        $this->assertSame(0, Website::query()->count());
    }

    private function rewrite(string $archive, callable $change): void
    {
        $zip = new ZipArchive;
        $zip->open($archive);
        $change($zip);
        $zip->close();
    }

    private function manifest(ZipArchive $zip, callable $change): void
    {
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $zip->addFromString('manifest.json', json_encode($change($manifest)));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function refusedArchives(): array
    {
        return [
            'an altered file' => ['altered', 'checksum'],
            'a file the manifest does not list' => ['extra', 'not listed'],
            'an entry that climbs out' => ['climbing', 'unsafe'],
            'a newer version' => ['version', 'newer'],
            'a migration this code does not have' => ['migration', 'newer'],
            'not a backup' => ['manifest', 'not a Perysee backup'],
        ];
    }

    #[DataProvider('refusedArchives')]
    public function test_a_damaged_or_newer_archive_is_refused_before_anything_changes(string $case, string $reason): void
    {
        Website::factory()->create();
        $archive = $this->archive();
        DB::table('websites')->delete();
        $this->rewrite($archive, function (ZipArchive $zip) use ($case): void {
            match ($case) {
                'altered' => $zip->addFromString('env', 'APP_KEY=other'),
                'extra' => $zip->addFromString('files/private/evil.php', '<?php'),
                'climbing' => $this->manifest($zip, function (array $manifest) use ($zip): array {
                    $zip->addFromString('files/private/../../evil.php', 'x');
                    $manifest['files']['files/private/../../evil.php'] = ['sha256' => hash('sha256', 'x'), 'mode' => 0644];

                    return $manifest;
                }),
                'version' => $this->manifest($zip, fn (array $manifest): array => ['version' => '999.0.0'] + $manifest),
                'migration' => $this->manifest($zip, fn (array $manifest): array => ['migrations' => [...$manifest['migrations'], '2099_01_01_000000_from_the_future']] + $manifest),
                'manifest' => $zip->deleteName('manifest.json'),
            };
        });

        [$code, $output] = $this->restore($archive);

        $this->assertSame(1, $code);
        $this->assertStringContainsString($reason, $output);
        $this->assertSame(0, Website::query()->count());
        $this->assertFalse($this->app->isDownForMaintenance());
        $this->assertSame([], glob(storage_path('app/private/updates/work-*')) ?: []);
    }

    private function moveToAnotherKey(): void
    {
        file_put_contents($this->installationDirectory.'/.env', 'APP_KEY="'.self::OTHER_KEY."\"\nDB_PASSWORD=\"new-server\"\n");
        config(['app.key' => self::OTHER_KEY]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    }

    public function test_on_another_server_the_application_key_follows_the_data(): void
    {
        $secret = Crypt::encryptString('two factor secret');
        $archive = $this->archive();
        $this->moveToAnotherKey();

        [$code, $output] = $this->restore($archive);

        $this->assertSame(0, $code, $output);
        $environment = (string) file_get_contents($this->installationDirectory.'/.env');
        $this->assertStringContainsString('APP_KEY="'.self::KEY.'"', $environment);
        $this->assertStringContainsString('DB_PASSWORD="new-server"', $environment);
        $this->assertSame(self::KEY, config('app.key'));
        $this->assertSame('two factor secret', Crypt::decryptString($secret));
        $this->assertStringNotContainsString(self::KEY, $output);
        $this->assertStringNotContainsString(self::OTHER_KEY, $output);
    }

    public function test_a_key_set_by_the_environment_must_be_changed_by_hand_first(): void
    {
        Website::factory()->create();
        $archive = $this->archive();
        DB::table('websites')->delete();
        $this->moveToAnotherKey();
        ProcessEnvironment::remember(['APP_KEY']);

        [$code, $output] = $this->restore($archive);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('application-key', $output);
        $this->assertStringNotContainsString(self::KEY, $output);
        $this->assertSame(0, Website::query()->count());
    }

    public function test_an_instance_already_in_maintenance_stays_there(): void
    {
        $archive = $this->archive();
        Artisan::call('down');

        [$code, $output] = $this->restore($archive);

        $this->assertSame(0, $code, $output);
        $this->assertTrue($this->app->isDownForMaintenance());
        Artisan::call('up');
    }

    public function test_a_dump_that_cannot_be_imported_leaves_the_instance_in_maintenance(): void
    {
        $archive = $this->archive();
        $this->rewrite($archive, function (ZipArchive $zip): void {
            $name = 'database.sql.gz';
            $broken = (string) gzencode("THIS IS NOT SQL 'private value';\n");
            $zip->addFromString($name, $broken);
            $this->manifest($zip, function (array $manifest) use ($name, $broken): array {
                $manifest['files'][$name]['sha256'] = hash('sha256', $broken);

                return $manifest;
            });
        });

        [$code, $output] = $this->restore($archive);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('maintenance', $output);
        $this->assertStringNotContainsString('private value', $output);
        $this->assertTrue($this->app->isDownForMaintenance());
        Artisan::call('up');
        $this->artisan('migrate:fresh')->assertSuccessful();
    }
}
