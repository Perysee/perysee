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

use App\Analytics\InstanceHealth;
use App\Installation\InstallationState;
use App\Mail\MailSettings;
use App\Models\User;
use App\Modules\Catalog\CatalogEntry;
use App\Modules\Catalog\CatalogException;
use App\Modules\Catalog\CatalogInstaller;
use App\Modules\Catalog\CatalogSignature;
use App\Modules\Catalog\CatalogUpdater;
use App\Modules\Catalog\ModuleCatalog;
use App\Modules\ModuleInstaller;
use App\Modules\ModuleRegistry;
use App\Updates\AvailableUpdates;
use App\Updates\UpdateNotifier;
use App\Updates\UpdatePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

class CatalogUpdaterTest extends TestCase
{
    use RefreshDatabase;

    private const CATALOG = 'https://api.perysee.test/api/v1/catalog/modules';

    private string $secret;

    private string $modulesPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->make(InstallationState::class)->exclusive(fn () => $this->app->make(InstallationState::class)->complete());
        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $this->modulesPath = $this->installationDirectory.'/modules';
        mkdir($this->modulesPath);
        config([
            'perysee.modules_path' => $this->modulesPath,
            'perysee.modules_backup_path' => $this->installationDirectory.'/modules-backup',
            'perysee.version' => '0.21.0',
            'perysee.module_uploads' => true,
            'perysee.module_catalog' => ['enabled' => true, 'url' => self::CATALOG, 'keys_path' => ''],
            'perysee.update.check' => false,
            'app.schedule_timezone' => 'UTC',
        ]);
        $this->app->instance(CatalogSignature::class, new CatalogSignature(['k1' => base64_encode(sodium_crypto_sign_publickey($pair))]));
        foreach ([ModuleRegistry::class, ModuleCatalog::class, ModuleInstaller::class, CatalogInstaller::class] as $class) {
            $this->app->forgetInstance($class);
        }
        Carbon::setTestNow(Carbon::parse('2026-12-14 03:10:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function archive(string $id, string $version, array $manifest = []): string
    {
        $path = $this->installationDirectory.'/'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('module.json', json_encode($manifest + ['id' => $id, 'name' => ucfirst($id), 'version' => $version, 'core' => '0.1.0', 'api' => 1]));
        $zip->addFromString('src/Marker.php', "<?php // {$version}");
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /** Publishes these modules in the catalog: [archive bytes, entry overrides] each; a null archive fails to download. */
    private function catalog(array $modules): void
    {
        $entries = [];
        $routes = [];
        foreach ($modules as [$bytes, $overrides]) {
            $slug = $overrides['slug'];
            $url = "https://github.com/Perysee/app/releases/download/{$slug}/{$slug}.zip";
            $entry = $overrides + [
                'name' => ucfirst($slug), 'description' => 'A module.', 'version' => '1.0.0', 'requiredPlan' => 'free',
                'stability' => 'beta', 'tier' => 'official', 'api' => 1, 'core' => '0.1.0', 'downloadUrl' => $url, 'sha256' => hash('sha256', $bytes ?? 'missing'), 'keyId' => 'k1',
            ];
            $entry['signature'] = base64_encode(sodium_crypto_sign_detached(CatalogEntry::canonicalPayload($entry, 1), $this->secret));
            $entries[] = $entry;
            $routes[$url] = $bytes === null ? Http::response('', 500) : Http::response($bytes);
        }
        Http::swap(new HttpFactory);
        Http::fake([self::CATALOG => Http::response(['data' => $entries]), ...$routes]);
        $this->app->make(ModuleCatalog::class)->refresh();
    }

    /** Installs version 1.0.0 of these modules from the catalog and enables them. */
    private function installed(array $slugs, array $manifests = []): void
    {
        $this->catalog(array_map(fn (string $slug): array => [$this->archive($slug, '1.0.0', $manifests[$slug] ?? []), ['slug' => $slug, 'stability' => $manifests[$slug]['stability'] ?? 'beta']], $slugs));
        foreach ($slugs as $slug) {
            $this->app->make(CatalogInstaller::class)->install($slug);
            $this->app->make(ModuleRegistry::class)->enable($slug, acceptRisk: true);
        }
    }

    private function module(string $slug): array
    {
        $this->app->make(ModuleRegistry::class)->refresh();
        $module = $this->app->make(ModuleRegistry::class)->all()[$slug];

        return [$module->manifest->version, $module->enabled];
    }

    public function test_an_enabled_module_is_updated_and_enabled_again_in_one_step(): void
    {
        $this->installed(['example']);
        $this->catalog([[$this->archive('example', '1.1.0'), ['slug' => 'example', 'version' => '1.1.0']]]);

        $manifest = $this->app->make(CatalogUpdater::class)->update('example');

        $this->assertSame('1.1.0', $manifest->version);
        $this->assertSame(['1.1.0', true], $this->module('example'));
        $this->assertSame('1.1.0', DB::table('modules')->where('id', 'example')->value('version'));
    }

    public function test_a_failed_download_enables_the_previous_version_again(): void
    {
        $this->installed(['example']);
        $this->catalog([[null, ['slug' => 'example', 'version' => '1.1.0']]]);

        try {
            $this->app->make(CatalogUpdater::class)->update('example');
            $this->fail('The update should fail.');
        } catch (CatalogException) {
        }

        $this->assertSame(['1.0.0', true], $this->module('example'));
    }

    public function test_a_new_version_that_cannot_be_enabled_stays_disabled_and_says_so(): void
    {
        $this->installed(['example']);
        $this->catalog([[$this->archive('example', '1.1.0', ['requires' => ['missing']]), ['slug' => 'example', 'version' => '1.1.0']]]);

        try {
            $this->app->make(CatalogUpdater::class)->update('example');
            $this->fail('The update should fail.');
        } catch (CatalogException $exception) {
            $this->assertStringContainsString('could not be enabled again', $exception->getMessage());
            $this->assertStringContainsString('It stays disabled', $exception->getMessage());
        }

        $this->assertSame(['1.1.0', false], $this->module('example'));
    }

    public function test_the_modules_page_updates_an_enabled_module_without_disabling_it_first(): void
    {
        $this->installed(['example']);
        $this->catalog([[$this->archive('example', '1.1.0'), ['slug' => 'example', 'version' => '1.1.0']]]);
        $entry = $this->app->make(ModuleCatalog::class)->entry('example');
        $this->assertSame(['state' => 'update', 'reason' => null], $this->app->make(CatalogInstaller::class)->stateOf($entry, $this->app->make(ModuleRegistry::class)->all()['example']));

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post('/settings/modules/catalog/example/install')
            ->assertRedirect('/settings/modules')
            ->assertSessionHas('status', 'Module Example updated to 1.1.0 and enabled again.');

        $this->assertSame(['1.1.0', true], $this->module('example'));
    }

    public function test_the_automatic_pass_updates_modules_from_the_catalog_that_the_setting_allows(): void
    {
        app(MailSettings::class)->save(['enabled' => true, 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'starttls', 'username' => 'mailer', 'password' => 'a-long-enough-password', 'from_address' => 'noreply@example.com', 'from_name' => 'Acme']);
        User::factory()->create(['is_admin' => true, 'email' => 'admin@example.com']);
        $this->installed(['alpha', 'beta', 'gamma'], ['gamma' => ['stability' => 'experimental']]);
        // A module copied from an archive is never updated alone.
        app(InstanceHealth::class)->put(ModuleCatalog::SOURCES, array_diff_key($this->app->make(ModuleCatalog::class)->sources(), ['beta' => true]));
        $this->catalog([
            [$this->archive('alpha', '1.0.1'), ['slug' => 'alpha', 'version' => '1.0.1']],
            [$this->archive('beta', '1.0.1'), ['slug' => 'beta', 'version' => '1.0.1']],
            [$this->archive('gamma', '1.0.1', ['stability' => 'experimental']), ['slug' => 'gamma', 'version' => '1.0.1', 'stability' => 'experimental']],
        ]);

        $this->artisan('perysee:update:auto')->assertSuccessful();

        $this->assertSame(['1.0.1', true], $this->module('alpha'));
        $this->assertSame(['1.0.0', true], $this->module('beta'));
        $this->assertSame(['1.0.0', true], $this->module('gamma'));
        $subjects = DB::table('outgoing_mail')->pluck('payload')->map(fn (string $payload): string => json_decode($payload, true)['subject'])->all();
        $this->assertSame(['Module Alpha was updated to 1.0.1'], $subjects);
    }

    public function test_a_minor_module_version_waits_for_the_minor_mode_and_a_failure_is_not_retried(): void
    {
        $this->installed(['example']);
        $this->catalog([[$this->archive('example', '1.1.0', ['requires' => ['missing']]), ['slug' => 'example', 'version' => '1.1.0']]]);

        $this->artisan('perysee:update:auto')->assertSuccessful();
        $this->assertSame(['1.0.0', true], $this->module('example'), 'Fixes only by default.');

        app(UpdatePolicy::class)->save('minor', 3, []);
        $this->app->forgetInstance(UpdatePolicy::class);
        $this->artisan('perysee:update:auto')->assertSuccessful();
        $this->assertSame(['1.1.0', false], $this->module('example'));

        // Enabled again by hand at 1.0.0: the failed version is not installed again alone.
        $this->catalog([[$this->archive('example', '1.0.0'), ['slug' => 'example', 'version' => '1.0.0']]]);
        $this->assertTrue(app(UpdatePolicy::class)->attempted('module:example', '1.1.0'));
    }

    public function test_module_updates_are_announced_once_per_version(): void
    {
        app(MailSettings::class)->save(['enabled' => true, 'host' => 'smtp.example.com', 'port' => 587, 'encryption' => 'starttls', 'username' => 'mailer', 'password' => 'a-long-enough-password', 'from_address' => 'noreply@example.com', 'from_name' => 'Acme']);
        User::factory()->create(['is_admin' => true, 'email' => 'admin@example.com']);
        $this->installed(['example']);
        $this->catalog([[$this->archive('example', '1.1.0'), ['slug' => 'example', 'version' => '1.1.0']]]);

        $this->assertSame(['example' => ['name' => 'Example', 'from' => '1.0.0', 'to' => '1.1.0', 'enabled' => true, 'catalog' => true]], $this->app->make(AvailableUpdates::class)->modules());
        $this->assertSame(1, $this->app->make(UpdateNotifier::class)->announce());
        $this->assertSame(0, $this->app->make(UpdateNotifier::class)->announce());

        $payload = json_decode(DB::table('outgoing_mail')->sole()->payload, true);
        $this->assertSame('A module update is available', $payload['subject']);
        $this->assertStringContainsString('Example 1.0.0 → 1.1.0', $payload['body']);
    }
}
