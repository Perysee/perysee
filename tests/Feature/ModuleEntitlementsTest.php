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
use App\Modules\Catalog\CatalogSignature;
use App\Modules\Catalog\ModuleCatalog;
use App\Modules\ModuleEntitlements;
use App\Modules\ModuleFailures;
use App\Modules\ModuleLoader;
use App\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\SignsLicenses;
use Tests\TestCase;

/**
 * A paid module runs only while the license of the instance lists its entitlement. It is never deleted, its data stays,
 * and the rest of Perysee keeps working.
 */
class ModuleEntitlementsTest extends TestCase
{
    use RefreshDatabase;
    use SignsLicenses;

    private string $modulesPath;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->modulesPath = $this->installationDirectory.'/modules';
        mkdir($this->modulesPath);
        config(['perysee.modules_path' => $this->modulesPath, 'perysee.version' => '0.1.1']);
        $this->trustLicenseKey();
        $pair = sodium_crypto_sign_keypair();
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $this->app->instance(CatalogSignature::class, new CatalogSignature(['k1' => base64_encode(sodium_crypto_sign_publickey($pair))]));
        foreach ([ModuleRegistry::class, ModuleLoader::class, ModuleCatalog::class, ModuleEntitlements::class] as $class) {
            $this->app->forgetInstance($class);
        }
    }

    /** Writes a module whose provider records that it booted. Ids are unique per test: classes cannot be redeclared. */
    private function makeModule(string $id): void
    {
        $segment = Str::studly($id);
        File::ensureDirectoryExists($this->modulesPath.'/'.$id.'/src');
        file_put_contents($this->modulesPath.'/'.$id.'/module.json', json_encode([
            'id' => $id, 'name' => $segment, 'version' => '1.0.0', 'core' => '0.1.0', 'entitlement' => $id,
        ]));
        file_put_contents($this->modulesPath.'/'.$id.'/src/ModuleServiceProvider.php', <<<PHP
        <?php

        namespace Perysee\\Modules\\{$segment};

        use Illuminate\\Support\\ServiceProvider;

        class ModuleServiceProvider extends ServiceProvider
        {
            public function boot(): void
            {
                app()->instance('{$id}.booted', true);
            }
        }
        PHP);
    }

    /** Records the module as installed from the catalog with this plan, as CatalogInstaller does. */
    private function installedFromCatalog(string $id, string $plan): void
    {
        app(InstanceHealth::class)->put(ModuleCatalog::SOURCES, [$id => [
            'tier' => 'official', 'version' => '1.0.0', 'sha256' => str_repeat('ab', 32), 'at' => now('UTC')->toIso8601String(),
            'requiredPlan' => $plan, 'entitlement' => $id,
        ]]);
    }

    private function booted(string $id): bool
    {
        return app()->bound("{$id}.booted");
    }

    private function freshLoader(): ModuleLoader
    {
        foreach ([ModuleRegistry::class, ModuleLoader::class, ModuleEntitlements::class] as $class) {
            $this->app->forgetInstance($class);
        }

        return app(ModuleLoader::class);
    }

    public function test_a_paid_module_cannot_be_enabled_without_a_license_that_lists_it(): void
    {
        $this->makeModule('paid-enable');
        $this->installedFromCatalog('paid-enable', 'pro');

        try {
            app(ModuleRegistry::class)->enable('paid-enable');
            $this->fail('A paid module needs its license.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('license', $exception->getMessage());
        }
        $this->assertFalse(app(ModuleRegistry::class)->all()['paid-enable']->enabled);

        $this->holdLicense(['entitlements' => ['paid-enable']]);
        app(ModuleRegistry::class)->enable('paid-enable');
        $this->assertTrue(app(ModuleRegistry::class)->all()['paid-enable']->enabled);
    }

    public function test_a_paid_module_is_loaded_while_the_license_lists_it_and_skipped_without_a_failure_after(): void
    {
        $this->makeModule('paid-load');
        $this->installedFromCatalog('paid-load', 'pro');
        $this->holdLicense(['entitlements' => ['paid-load']]);
        app(ModuleRegistry::class)->enable('paid-load');

        app(ModuleLoader::class)->load();
        $this->assertTrue($this->booted('paid-load'));

        // The license lapses: the module stays installed and enabled, its data stays, it is simply not loaded.
        $this->app->forgetInstance('paid-load.booted');
        $this->holdLicense(['entitlements' => ['paid-load']], now('UTC')->subDays(20)->toIso8601String());
        $loader = $this->freshLoader();
        $loader->load();

        $this->assertFalse($this->booted('paid-load'));
        $this->assertArrayHasKey('paid-load', $loader->unlicensed());
        $this->assertSame([], $loader->failures());
        $this->assertSame(0, app(ModuleFailures::class)->total('paid-load'));
        $this->assertTrue((bool) DB::table('modules')->where('id', 'paid-load')->value('enabled'));
    }

    public function test_free_modules_and_uploaded_modules_need_no_license(): void
    {
        $this->makeModule('free-catalog');
        $this->makeModule('own-upload');
        $this->installedFromCatalog('free-catalog', 'free');

        app(ModuleRegistry::class)->enable('free-catalog');
        app(ModuleRegistry::class)->enable('own-upload');
        app(ModuleLoader::class)->load();

        $this->assertTrue($this->booted('free-catalog'));
        $this->assertTrue($this->booted('own-upload'));
    }

    public function test_an_uploaded_copy_of_a_module_the_signed_catalog_lists_as_paid_needs_the_license_too(): void
    {
        $this->makeModule('paid-upload');
        $entry = [
            'slug' => 'paid-upload', 'name' => 'Paid', 'description' => '', 'version' => '1.0.0', 'requiredPlan' => 'agency',
            'stability' => 'stable', 'tier' => 'official', 'api' => 1, 'core' => '0.1.0', 'entitlement' => 'paid-upload',
            'downloadUrl' => self::LICENSING_API.'/api/v1/modules/paid-upload/download', 'sha256' => str_repeat('ab', 32),
            'keyId' => 'k1', 'signatureVersion' => 2,
        ];
        $entry['signature'] = base64_encode(sodium_crypto_sign_detached(CatalogEntry::canonicalPayload($entry, 2), $this->secret));
        app(InstanceHealth::class)->put(ModuleCatalog::STATE, ['entries' => [$entry], 'checked_at' => now('UTC')->toIso8601String(), 'error' => null]);

        $this->expectException(RuntimeException::class);
        app(ModuleRegistry::class)->enable('paid-upload');
    }

    public function test_an_unsigned_claim_that_a_module_is_paid_is_ignored(): void
    {
        $this->makeModule('claimed');
        $entry = [
            'slug' => 'claimed', 'name' => 'Claimed', 'description' => '', 'version' => '1.0.0', 'requiredPlan' => 'pro',
            'stability' => 'stable', 'tier' => 'official', 'api' => 1, 'core' => '0.1.0', 'entitlement' => 'claimed', 'signatureVersion' => 2,
            'downloadUrl' => null, 'sha256' => null, 'signature' => null, 'keyId' => null,
        ];
        app(InstanceHealth::class)->put(ModuleCatalog::STATE, ['entries' => [$entry], 'checked_at' => now('UTC')->toIso8601String(), 'error' => null]);

        app(ModuleRegistry::class)->enable('claimed');
        app(ModuleLoader::class)->load();

        $this->assertTrue($this->booted('claimed'));
    }

    public function test_loading_several_paid_modules_reads_the_license_once(): void
    {
        $reads = function (array $ids): int {
            $sources = [];
            foreach ($ids as $id) {
                $this->makeModule($id);
                $sources[$id] = ['tier' => 'official', 'version' => '1.0.0', 'sha256' => str_repeat('ab', 32), 'at' => now('UTC')->toIso8601String(), 'requiredPlan' => 'pro', 'entitlement' => $id];
            }
            app(InstanceHealth::class)->put(ModuleCatalog::SOURCES, $sources);
            $this->holdLicense(['entitlements' => $ids]);
            DB::table('modules')->update(['enabled' => false]);
            $this->app->forgetInstance(ModuleRegistry::class);
            foreach ($ids as $id) {
                app(ModuleRegistry::class)->enable($id);
            }
            $loader = $this->freshLoader();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $loader->load();
            $count = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'analytics_state'))->count();
            DB::disableQueryLog();
            $this->assertTrue($this->booted(end($ids)));

            return $count;
        };

        $one = $reads(['paid-cost-a']);
        $three = $reads(['paid-cost-b', 'paid-cost-c', 'paid-cost-d']);
        $this->assertSame($one, $three, "the license is read {$one} times for one paid module and {$three} times for three");
    }
}
