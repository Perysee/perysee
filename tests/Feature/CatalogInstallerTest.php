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
use App\Modules\Catalog\CatalogEntry;
use App\Modules\Catalog\CatalogException;
use App\Modules\Catalog\CatalogInstaller;
use App\Modules\Catalog\CatalogSignature;
use App\Modules\Catalog\ModuleCatalog;
use App\Modules\ModuleInstaller;
use App\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Tests\Support\SignsLicenses;
use Tests\TestCase;
use ZipArchive;

class CatalogInstallerTest extends TestCase
{
    use RefreshDatabase;
    use SignsLicenses;

    private const CATALOG = 'https://api.perysee.test/api/v1/catalog/modules';

    private string $secret;

    private string $modulesPath;

    protected function setUp(): void
    {
        parent::setUp();
        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $this->modulesPath = $this->installationDirectory.'/modules';
        mkdir($this->modulesPath);
        config([
            'perysee.modules_path' => $this->modulesPath,
            'perysee.modules_backup_path' => $this->installationDirectory.'/modules-backup',
            'perysee.version' => '0.1.1',
            'perysee.module_uploads' => true,
            'perysee.module_catalog' => ['enabled' => true, 'url' => self::CATALOG, 'keys_path' => ''],
        ]);
        $this->app->instance(CatalogSignature::class, new CatalogSignature(['k1' => base64_encode(sodium_crypto_sign_publickey($pair))]));
        foreach ([ModuleRegistry::class, ModuleCatalog::class, ModuleInstaller::class, CatalogInstaller::class] as $class) {
            $this->app->forgetInstance($class);
        }
    }

    /**
     * A module archive in memory.
     *
     * @param  array<string, string>  $extra
     */
    private function archive(string $id = 'example', string $version = '1.0.0', array $extra = [], array $manifest = []): string
    {
        $path = $this->installationDirectory.'/'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('module.json', json_encode($manifest + ['id' => $id, 'name' => ucfirst($id), 'version' => $version, 'core' => '0.1.0', 'api' => 1]));
        foreach ($extra as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /**
     * Publishes $bytes as the download of a signed catalog entry and fakes both addresses.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function publish(string $bytes, array $overrides = [], ?string $served = null): string
    {
        $slug = $overrides['slug'] ?? 'example';
        $url = "https://github.com/Perysee/app/releases/download/v0.2.0/{$slug}.zip";
        $entry = $overrides + [
            'slug' => $slug, 'name' => ucfirst($slug), 'description' => 'A module.', 'version' => '1.0.0', 'requiredPlan' => 'free',
            'stability' => 'beta', 'tier' => 'official', 'api' => 1, 'core' => '0.1.0', 'downloadUrl' => $url, 'sha256' => hash('sha256', $bytes), 'keyId' => 'k1',
        ];
        $entry['signature'] = base64_encode(sodium_crypto_sign_detached(CatalogEntry::canonicalPayload($entry, $entry['signatureVersion'] ?? 1), $this->secret));
        Http::swap(new HttpFactory);
        Http::fake([self::CATALOG => Http::response(['data' => [$entry]]), $entry['downloadUrl'] => Http::response($served ?? $bytes), ...$this->routes]);
        $this->app->make(ModuleCatalog::class)->refresh();

        return $slug;
    }

    /** @var array<string, mixed> Extra faked addresses for the next publish(). */
    private array $routes = [];

    /**
     * Publishes a paid module as the API does: signed in version 2, downloaded from the API, which redirects to a
     * short-lived address on GitHub.
     */
    private function publishPaid(string $bytes, array $overrides = []): string
    {
        $slug = $overrides['slug'] ?? 'annotations';
        $this->routes = ['https://objects.githubusercontent.com/*' => Http::response($bytes)];
        $api = self::LICENSING_API."/api/v1/modules/{$slug}/download";
        $this->routes[$api] = Http::response('', 302, ['Location' => "https://objects.githubusercontent.com/{$slug}.zip?sig=short-lived"]);

        return $this->publish($bytes, $overrides + ['slug' => $slug, 'requiredPlan' => 'pro', 'entitlement' => $slug, 'signatureVersion' => 2, 'downloadUrl' => $api], served: '');
    }

    private function installer(): CatalogInstaller
    {
        return $this->app->make(CatalogInstaller::class);
    }

    private function nothingWritten(): void
    {
        $this->assertSame([], array_values(array_diff(scandir($this->modulesPath), ['.', '..'])));
    }

    public function test_a_signed_free_module_is_downloaded_verified_and_installed_disabled(): void
    {
        $bytes = $this->archive(extra: ['src/Marker.php' => '<?php // ok']);
        $slug = $this->publish($bytes);

        $manifest = $this->installer()->install($slug);

        $this->assertSame('1.0.0', $manifest->version);
        $this->assertFileExists($this->modulesPath.'/example/src/Marker.php');
        $module = $this->app->make(ModuleRegistry::class)->all()['example'];
        $this->assertFalse($module->enabled);
        $source = $this->app->make(ModuleCatalog::class)->sources()['example'];
        $this->assertSame(['tier' => 'official', 'version' => '1.0.0', 'sha256' => hash('sha256', $bytes)], array_intersect_key($source, array_flip(['tier', 'version', 'sha256'])));
    }

    public function test_a_catalog_remembered_before_a_new_version_was_published_is_asked_again_before_installing(): void
    {
        // The instance remembers 1.1.0, then 1.2.0 is published: the download address names no version and serves 1.2.0.
        $this->publish($this->archive(version: '1.1.0'), ['version' => '1.1.0']);
        $newer = $this->archive(version: '1.2.0');
        $entry = [
            'slug' => 'example', 'name' => 'Example', 'description' => 'A module.', 'version' => '1.2.0', 'requiredPlan' => 'free',
            'stability' => 'beta', 'tier' => 'official', 'api' => 1, 'core' => '0.1.0',
            'downloadUrl' => 'https://github.com/Perysee/app/releases/download/v0.2.0/example.zip', 'sha256' => hash('sha256', $newer), 'keyId' => 'k1',
        ];
        $entry['signature'] = base64_encode(sodium_crypto_sign_detached(CatalogEntry::canonicalPayload($entry, 1), $this->secret));
        Http::swap(new HttpFactory);
        Http::fake([self::CATALOG => Http::response(['data' => [$entry]]), $entry['downloadUrl'] => Http::response($newer)]);

        $manifest = $this->installer()->install('example');

        $this->assertSame('1.2.0', $manifest->version);
        $this->assertSame('1.2.0', $this->app->make(ModuleCatalog::class)->sources()['example']['version']);
    }

    public function test_an_unreachable_catalog_at_install_time_falls_back_on_the_remembered_entry(): void
    {
        $bytes = $this->archive();
        $slug = $this->publish($bytes);
        $url = "https://github.com/Perysee/app/releases/download/v0.2.0/{$slug}.zip";
        Http::swap(new HttpFactory);
        Http::fake([self::CATALOG => Http::failedConnection(), $url => Http::response($bytes)]);

        $this->assertSame('1.0.0', $this->installer()->install($slug)->version);
    }

    public function test_an_archive_that_does_not_match_the_signed_checksum_is_refused_and_nothing_is_written(): void
    {
        $slug = $this->publish($this->archive(), served: $this->archive(extra: ['src/Evil.php' => '<?php // swapped']));

        try {
            $this->installer()->install($slug);
            $this->fail('A swapped archive must be refused.');
        } catch (CatalogException $exception) {
            $this->assertStringContainsString('checksum', $exception->getMessage());
        }

        $this->nothingWritten();
        $this->assertArrayNotHasKey('example', $this->app->make(ModuleCatalog::class)->sources());
    }

    public function test_an_entry_with_a_bad_signature_is_never_downloaded(): void
    {
        $bytes = $this->archive();
        $slug = $this->publish($bytes);
        $stored = $this->app->make(ModuleCatalog::class)->stored();
        $stored['entries'][0]['sha256'] = str_repeat('0', 64);
        app(InstanceHealth::class)->put(ModuleCatalog::STATE, $stored);
        // The catalog cannot be asked again, so the remembered (tampered) entry is the one used.
        Http::swap(new HttpFactory);
        Http::fake([self::CATALOG => Http::failedConnection(), 'https://github.com/*' => Http::response($bytes)]);

        try {
            $this->installer()->install($slug);
            $this->fail('A tampered entry must be refused.');
        } catch (CatalogException $exception) {
            $this->assertStringContainsString('signature', $exception->getMessage());
        }

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'github.com'));
        $this->nothingWritten();
    }

    public function test_a_paid_module_covered_by_the_license_is_downloaded_with_the_installation_token_from_the_api_only(): void
    {
        $this->trustLicenseKey();
        $this->holdLicense(['entitlements' => ['annotations']]);
        $bytes = $this->archive('annotations', manifest: ['entitlement' => 'annotations']);
        $slug = $this->publishPaid($bytes);

        $manifest = $this->installer()->install($slug);

        $this->assertSame('annotations', $manifest->id);
        $this->assertFalse($this->app->make(ModuleRegistry::class)->all()['annotations']->enabled);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), self::LICENSING_API.'/api/v1/modules/annotations/download')
            && $request->header('Authorization') === ['Bearer '.$this->fakeInstallationToken()]);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://objects.githubusercontent.com/'));
        Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'https://objects.githubusercontent.com/') && $request->hasHeader('Authorization'));
        $source = $this->app->make(ModuleCatalog::class)->sources()['annotations'];
        $this->assertSame(['requiredPlan' => 'pro', 'entitlement' => 'annotations'], array_intersect_key($source, array_flip(['requiredPlan', 'entitlement'])));
    }

    public function test_a_paid_module_is_refused_without_a_license_that_covers_it_and_nothing_is_downloaded(): void
    {
        $this->trustLicenseKey();
        $slug = $this->publishPaid($this->archive('annotations'));

        foreach ([null, ['entitlements' => ['example']], ['entitlements' => ['annotations'], 'validUntil' => now('UTC')->subDay()->toIso8601String()]] as $license) {
            if ($license !== null) {
                $this->holdLicense($license);
            }
            try {
                $this->installer()->install($slug);
                $this->fail('A paid module needs a license that covers it.');
            } catch (CatalogException $exception) {
                $this->assertStringContainsString('Pro', $exception->getMessage());
            }
        }

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/download') || str_contains($request->url(), 'githubusercontent'));
        $this->nothingWritten();
    }

    public function test_a_paid_module_signed_in_version_1_is_never_installed(): void
    {
        $this->trustLicenseKey();
        $this->holdLicense(['entitlements' => ['annotations']]);
        $slug = $this->publish($this->archive('annotations'), ['slug' => 'annotations', 'requiredPlan' => 'pro']);

        $this->expectException(CatalogException::class);
        try {
            $this->installer()->install($slug);
        } finally {
            Http::assertNotSent(fn ($request) => str_contains($request->url(), 'github.com'));
            $this->nothingWritten();
        }
    }

    public function test_the_token_never_leaves_for_an_address_outside_the_licensing_api(): void
    {
        $this->trustLicenseKey();
        $this->holdLicense(['entitlements' => ['annotations']]);
        $bytes = $this->archive('annotations', manifest: ['entitlement' => 'annotations']);
        $slug = $this->publish($bytes, ['slug' => 'annotations', 'requiredPlan' => 'pro', 'entitlement' => 'annotations', 'signatureVersion' => 2]);

        $this->installer()->install($slug);

        Http::assertNotSent(fn ($request) => $request->hasHeader('Authorization'));
    }

    public function test_an_archive_whose_manifest_names_another_entitlement_is_refused(): void
    {
        $this->trustLicenseKey();
        $this->holdLicense(['entitlements' => ['annotations']]);
        $slug = $this->publishPaid($this->archive('annotations', manifest: ['entitlement' => 'something-else']));

        try {
            $this->installer()->install($slug);
            $this->fail('The manifest must name the signed entitlement.');
        } catch (CatalogException $exception) {
            $this->assertStringContainsString('entitlement', $exception->getMessage());
        }
        $this->nothingWritten();
    }

    public function test_a_module_for_another_module_api_or_a_newer_core_is_refused_with_the_reason(): void
    {
        $other = $this->publish($this->archive('future'), ['slug' => 'future', 'api' => 2]);
        try {
            $this->installer()->install($other);
            $this->fail('Another module API must be refused.');
        } catch (CatalogException $exception) {
            $this->assertStringContainsString('module API 2', $exception->getMessage());
        }

        $newer = $this->publish($this->archive('recent'), ['slug' => 'recent', 'core' => '9.0.0']);
        try {
            $this->installer()->install($newer);
            $this->fail('A newer Core is required.');
        } catch (CatalogException $exception) {
            $this->assertStringContainsString('9.0.0', $exception->getMessage());
        }
        $this->nothingWritten();
    }

    public function test_an_archive_whose_manifest_disagrees_with_the_signed_entry_is_refused_before_writing(): void
    {
        $slug = $this->publish($this->archive('example', '2.0.0'), ['version' => '1.0.0']);

        $this->expectException(CatalogException::class);
        $this->expectExceptionMessage('does not match');
        try {
            $this->installer()->install($slug);
        } finally {
            $this->nothingWritten();
        }
    }

    public function test_an_oversized_download_is_refused(): void
    {
        config(['perysee.module_upload_max_kb' => 1]);
        $slug = $this->publish($this->archive(extra: ['dist/module.js' => bin2hex(random_bytes(2048))]));

        $this->expectException(CatalogException::class);
        $this->expectExceptionMessage('too large');
        $this->installer()->install($slug);
    }

    public function test_a_newer_catalog_version_updates_a_disabled_installed_module_and_keeps_a_backup(): void
    {
        $this->publish($this->archive(extra: ['src/Marker.php' => '<?php // v1']));
        $this->installer()->install('example');
        $this->publish($this->archive('example', '1.1.0', ['src/Marker.php' => '<?php // v2']), ['version' => '1.1.0']);

        $manifest = $this->installer()->install('example');

        $this->assertSame('1.1.0', $manifest->version);
        $this->assertStringContainsString('v2', file_get_contents($this->modulesPath.'/example/src/Marker.php'));
        $this->assertCount(1, glob($this->installationDirectory.'/modules-backup/example-1.0.0-*'));
        $this->assertSame('1.1.0', $this->app->make(ModuleCatalog::class)->sources()['example']['version']);
    }

    public function test_the_command_installs_from_the_catalog_and_reports_a_refusal(): void
    {
        $slug = $this->publish($this->archive());

        $this->artisan('perysee:modules', ['action' => 'install-from-catalog', 'module' => $slug])->expectsOutputToContain('example 1.0.0')->assertSuccessful();
        $this->artisan('perysee:modules', ['action' => 'install-from-catalog', 'module' => 'ghost'])->expectsOutputToContain('not in the catalog')->assertFailed();
    }
}
