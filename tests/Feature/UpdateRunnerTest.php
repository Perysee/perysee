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

use App\Updates\UpdateException;
use App\Updates\UpdateOptions;
use App\Updates\UpdateRunner;
use App\Updates\UpdateStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;
use ZipArchive;

/**
 * Runs a whole update against a temporary copy of an installation: the real application tree is never touched.
 * The "artisan" of each version is a small script, so the second process the update starts is really run.
 */
class UpdateRunnerTest extends TestCase
{
    use RefreshDatabase;

    private string $live;

    private string $archive;

    private const ARCHIVE_URL = 'https://downloads.test/perysee.zip';

    protected function setUp(): void
    {
        parent::setUp();
        $this->live = $this->installationDirectory.'/live';
        mkdir($this->live.'/storage/framework', 0755, true);
        mkdir($this->live.'/storage/app/private', 0700, true);
        $this->app->setBasePath($this->live);
        $this->app->useStoragePath($this->live.'/storage');
        config(['perysee.environment_path' => $this->live.'/.env']);
        file_put_contents($this->live.'/.env', 'APP_KEY=base64:keep');
        mkdir($this->live.'/app');
        file_put_contents($this->live.'/app/Marker.php', 'old');
        file_put_contents($this->live.'/artisan', $this->fakeArtisan('old', finalize: 0));
        $this->archive = $this->release('9.9.9', finalize: 0);
    }

    /**
     * What `php artisan ...` does in the fixture: `up` and the finalize command reopen the site. Every call is
     * recorded as "{label} {command}", and the finalize command says whether a cached configuration is still there.
     */
    private function fakeArtisan(string $label, int $finalize, int $configCache = 0): string
    {
        $down = var_export($this->live.'/storage/framework/down', true);
        $calls = var_export($this->installationDirectory.'/artisan-calls.log', true);
        $config = var_export($this->live.'/bootstrap/cache/phpunit/config.php', true);

        return "<?php\n\$arguments = \$argv;\nfile_put_contents({$calls}, '{$label} '.(\$argv[1] ?? '').\"\\n\", FILE_APPEND);\nif (in_array('perysee:update:finalize', \$arguments, true)) {\n    echo \"finalizing {$label}\\n\";\n    echo file_exists({$config}) ? \"stale configuration cache\\n\" : \"no configuration cache\\n\";\n    if ({$finalize} === 0) { @unlink({$down}); }\n    exit({$finalize});\n}\nif (in_array('config:cache', \$arguments, true)) { exit({$configCache}); }\nif (in_array('up', \$arguments, true)) { @unlink({$down}); }\nexit(0);\n";
    }

    /** @return list<string> the artisan calls of the fixture, in order */
    private function artisanCalls(): array
    {
        $log = $this->installationDirectory.'/artisan-calls.log';

        return is_file($log) ? explode("\n", trim((string) file_get_contents($log))) : [];
    }

    /** Cache files the previous version left behind, at the paths phpunit.xml gives the framework. */
    private function cacheFilesOfThePreviousVersion(): array
    {
        mkdir($this->live.'/bootstrap/cache/phpunit', 0755, true);
        $files = [
            $this->app->getCachedConfigPath(), $this->app->getCachedEventsPath(), $this->app->getCachedRoutesPath(),
            $this->app->getCachedServicesPath(), $this->app->getCachedPackagesPath(),
        ];
        foreach ($files as $file) {
            $this->assertStringStartsWith($this->live.'/bootstrap/cache/', $file);
            file_put_contents($file, "<?php return ['perysee' => ['version' => '0.0.1']];");
        }

        return $files;
    }

    private function release(string $version, int $finalize, string $repository = 'Perysee/perysee'): string
    {
        $path = $this->installationDirectory.'/perysee.zip';
        @unlink($path);
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        foreach ([
            'artisan' => $this->fakeArtisan('new', $finalize), 'app/Marker.php' => 'new', 'config/perysee.php' => "<?php return ['version' => '{$version}'];",
            'public/index.php' => '<?php // front', 'public/build/manifest.json' => '{}', 'vendor/autoload.php' => '<?php',
            'vendor/composer/platform_check.php' => '<?php if (!(PHP_VERSION_ID >= 80300)) {}',
            'release.json' => json_encode(['version' => "v{$version}", 'repository' => $repository]),
        ] as $name => $contents) {
            $zip->addFromString('perysee/'.$name, $contents);
        }
        $zip->close();

        return $path;
    }

    private function publish(string $archive, ?string $sha256 = null): void
    {
        $sha256 ??= hash_file('sha256', $archive);
        Http::fake([
            'api.github.com/repos/Perysee/perysee/releases/*' => Http::response(['tag_name' => 'v9.9.9', 'draft' => false, 'published_at' => '2026-11-04T10:00:00Z', 'html_url' => 'https://github.com/Perysee/perysee/releases/tag/v9.9.9', 'assets' => [
                ['name' => 'perysee.zip', 'browser_download_url' => self::ARCHIVE_URL],
                ['name' => 'SHA256SUMS', 'browser_download_url' => 'https://downloads.test/SHA256SUMS'],
            ]]),
            'downloads.test/SHA256SUMS' => Http::response("{$sha256}  perysee.zip\n".str_repeat('0', 64)."  install.php\n"),
            'downloads.test/perysee.zip' => Http::response((string) file_get_contents($archive)),
        ]);
    }

    /**
     * @return list<string>
     */
    private function runUpdate(UpdateOptions $options): array
    {
        $lines = [];
        try {
            $this->app->make(UpdateRunner::class)->run($options, function (string $line) use (&$lines): void {
                $lines[] = $line;
            });
        } finally {
            $this->lines = $lines;
        }

        return $lines;
    }

    /** @var list<string> */
    private array $lines = [];

    public function test_an_update_downloads_verifies_backs_up_swaps_and_reopens_the_site(): void
    {
        $this->publish($this->archive);

        $lines = $this->runUpdate(new UpdateOptions(dump: 'php'));

        $this->assertSame('new', file_get_contents($this->live.'/app/Marker.php'));
        $this->assertSame('APP_KEY=base64:keep', file_get_contents($this->live.'/.env'));
        $this->assertFileDoesNotExist($this->live.'/storage/framework/down');
        $status = $this->app->make(UpdateStatus::class)->current();
        $this->assertSame('succeeded', $status['state']);
        $this->assertSame('9.9.9', $status['to']);
        $this->assertFileExists($status['backup'].'/database.sql.gz');
        $this->assertSame('APP_KEY=base64:keep', file_get_contents($status['backup'].'/env'));
        $this->assertSame('old', file_get_contents($status['backup'].'/previous/app/Marker.php'));
        $this->assertContains('  finalizing new', $lines);
        $this->assertDirectoryDoesNotExist($this->live.'/storage/app/private/updates/work-'.substr(basename(glob($this->live.'/storage/app/private/updates/work-*')[0] ?? 'x'), 5));
    }

    public function test_a_failed_finalization_restores_the_previous_files_and_reopens_when_no_migration_ran(): void
    {
        $this->archive = $this->release('9.9.9', finalize: 1);
        $this->publish($this->archive);

        try {
            $this->runUpdate(new UpdateOptions(dump: 'php'));
            $this->fail('The update should have failed.');
        } catch (UpdateException $exception) {
            $this->assertStringContainsString('could not finish the update', $exception->getMessage());
            $this->assertStringContainsString('back online', $exception->getMessage());
        }

        $this->assertSame('old', file_get_contents($this->live.'/app/Marker.php'));
        $this->assertSame('APP_KEY=base64:keep', file_get_contents($this->live.'/.env'));
        $this->assertFileDoesNotExist($this->live.'/storage/framework/down');
        $this->assertSame('failed', $this->app->make(UpdateStatus::class)->current()['state']);
    }

    public function test_the_caches_of_the_previous_version_are_removed_before_the_new_version_finalizes(): void
    {
        $files = $this->cacheFilesOfThePreviousVersion();
        $this->publish($this->archive);

        $lines = $this->runUpdate(new UpdateOptions(dump: 'php'));

        $this->assertContains('  no configuration cache', $lines);
        foreach ($files as $file) {
            $this->assertFileDoesNotExist($file);
        }
        $this->assertSame(['new perysee:update:finalize'], $this->artisanCalls());
    }

    public function test_a_rollback_clears_the_caches_then_builds_them_for_the_restored_version_before_reopening(): void
    {
        $this->app['env'] = 'production';
        $this->archive = $this->release('9.9.9', finalize: 1);
        $this->publish($this->archive);

        try {
            $this->runUpdate(new UpdateOptions(dump: 'php'));
            $this->fail('The update should have failed.');
        } catch (UpdateException $exception) {
            $this->assertStringContainsString('back online', $exception->getMessage());
        }

        $this->assertSame(['new perysee:update:finalize', 'old optimize:clear', 'old config:cache', 'old view:cache', 'old up'], $this->artisanCalls());
        $this->assertFileDoesNotExist($this->live.'/storage/framework/down');
    }

    public function test_caches_that_cannot_be_built_after_a_rollback_do_not_keep_the_instance_closed(): void
    {
        $this->app['env'] = 'production';
        file_put_contents($this->live.'/artisan', $this->fakeArtisan('old', finalize: 0, configCache: 1));
        Log::spy();
        $this->archive = $this->release('9.9.9', finalize: 1);
        $this->publish($this->archive);

        try {
            $this->runUpdate(new UpdateOptions(dump: 'php'));
            $this->fail('The update should have failed.');
        } catch (UpdateException $exception) {
            $this->assertStringContainsString('back online', $exception->getMessage());
        }

        $this->assertSame(['new perysee:update:finalize', 'old optimize:clear', 'old config:cache', 'old up'], $this->artisanCalls());
        $this->assertFileDoesNotExist($this->live.'/storage/framework/down');
        $this->assertNotEmpty(preg_grep('/framework caches could not be built \(config:cache/', $this->lines));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_the_rollback_command_clears_the_caches_of_the_new_version_and_builds_those_of_the_restored_one(): void
    {
        $this->publish($this->archive);
        $this->runUpdate(new UpdateOptions(dump: 'php'));
        unlink($this->installationDirectory.'/artisan-calls.log');
        $files = $this->cacheFilesOfThePreviousVersion();
        $this->app['env'] = 'production';

        $this->artisan('perysee:update:rollback', ['--yes' => true, '--up' => true])->assertSuccessful();

        $this->assertSame('old', file_get_contents($this->live.'/app/Marker.php'));
        foreach ($files as $file) {
            $this->assertFileDoesNotExist($file);
        }
        $this->assertSame(['old optimize:clear', 'old config:cache', 'old view:cache', 'old up'], $this->artisanCalls());
    }

    public function test_the_rollback_command_leaves_the_instance_closed_unless_asked(): void
    {
        $this->publish($this->archive);
        $this->runUpdate(new UpdateOptions(dump: 'php'));
        unlink($this->installationDirectory.'/artisan-calls.log');
        $this->app['env'] = 'production';

        $this->artisan('perysee:update:rollback', ['--yes' => true])->assertSuccessful();

        $this->assertSame(['old optimize:clear', 'old config:cache', 'old view:cache'], $this->artisanCalls());
    }

    public function test_an_archive_built_for_another_repository_is_refused_before_any_change(): void
    {
        $this->archive = $this->release('9.9.9', finalize: 0, repository: 'Someone/else');
        $this->publish($this->archive);

        try {
            $this->runUpdate(new UpdateOptions);
            $this->fail('The update should have failed.');
        } catch (UpdateException $exception) {
            $this->assertStringContainsString('another repository', $exception->getMessage());
        }

        $this->assertSame('old', file_get_contents($this->live.'/app/Marker.php'));
    }

    public function test_release_downloads_follow_redirects_over_https_only(): void
    {
        $client = new \ReflectionMethod(UpdateRunner::class, 'client');
        $options = (new \ReflectionProperty(PendingRequest::class, 'options'))
            ->getValue($client->invoke($this->app->make(UpdateRunner::class), 30));

        $this->assertSame(['https'], $options['allow_redirects']['protocols']);
    }

    public function test_a_tampered_archive_is_refused_before_any_change(): void
    {
        $this->publish($this->archive, str_repeat('a', 64));

        try {
            $this->runUpdate(new UpdateOptions);
            $this->fail('The update should have failed.');
        } catch (UpdateException $exception) {
            $this->assertStringContainsString('does not match its published SHA-256', $exception->getMessage());
        }

        $this->assertSame('old', file_get_contents($this->live.'/app/Marker.php'));
        $this->assertFileDoesNotExist($this->live.'/storage/framework/down');
        $this->assertDirectoryDoesNotExist($this->live.'/storage/app/private/updates/backups');
        $this->assertSame('failed', $this->app->make(UpdateStatus::class)->current()['state']);
    }

    public function test_nothing_happens_when_the_installed_version_is_the_latest(): void
    {
        $this->publish($this->archive);
        config(['perysee.version' => '9.9.9']);

        $lines = $this->runUpdate(new UpdateOptions);

        $this->assertSame(['Already up to date (9.9.9).'], $lines);
        $this->assertSame('old', file_get_contents($this->live.'/app/Marker.php'));
    }

    public function test_a_downloaded_archive_can_be_installed_with_its_published_checksum_and_no_network(): void
    {
        Http::fake();

        $this->runUpdate(new UpdateOptions(archive: $this->archive, sha256: hash_file('sha256', $this->archive), dump: 'php'));

        $this->assertSame('new', file_get_contents($this->live.'/app/Marker.php'));
        Http::assertNothingSent();
    }

    public function test_an_archive_needs_its_checksum(): void
    {
        $this->expectException(UpdateException::class);
        $this->expectExceptionMessage('--sha256');
        $this->runUpdate(new UpdateOptions(archive: $this->archive));
    }

    public function test_a_failing_backup_leaves_the_site_untouched_and_open(): void
    {
        $this->publish($this->archive);

        try {
            $this->runUpdate(new UpdateOptions(dump: 'external', dumpFile: $this->live.'/missing.sql'));
            $this->fail('The update should have failed.');
        } catch (UpdateException $exception) {
            $this->assertStringContainsString('does not exist or is empty', $exception->getMessage());
        }

        $this->assertSame('old', file_get_contents($this->live.'/app/Marker.php'));
        $this->assertFileDoesNotExist($this->live.'/storage/framework/down');
    }

    public function test_a_second_update_cannot_start_while_one_is_running(): void
    {
        mkdir($this->live.'/storage/app/private/updates', 0700, true);
        $held = fopen($this->live.'/storage/app/private/updates/update.lock', 'c');
        flock($held, LOCK_EX);

        try {
            $this->runUpdate(new UpdateOptions);
            $this->fail('The update should have been refused.');
        } catch (UpdateException $exception) {
            $this->assertSame('Another update, backup or restore is running.', $exception->getMessage());
        } finally {
            fclose($held);
        }
    }
}
