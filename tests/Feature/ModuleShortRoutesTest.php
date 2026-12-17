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

use App\Installation\InstallationState;
use App\Modules\ModuleExtensions;
use App\Modules\ModuleLoader;
use App\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ModuleShortRoutesTest extends TestCase
{
    use RefreshDatabase;

    private string $modulesPath;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->modulesPath = $this->installationDirectory.'/modules';
        mkdir($this->modulesPath);
        config(['perysee.modules_path' => $this->modulesPath, 'perysee.version' => '0.25.0']);
        app()->forgetInstance(ModuleRegistry::class);
        app()->forgetInstance(ModuleLoader::class);
        app()->forgetInstance(ModuleExtensions::class);
    }

    /** Ids are unique per test: a provider class cannot be declared twice in one process. */
    private function install(string $id, string $segment, string $routes = '', string $core = '0.25.0'): void
    {
        File::ensureDirectoryExists($this->modulesPath.'/'.$id.'/src');
        file_put_contents($this->modulesPath.'/'.$id.'/module.json', json_encode(['id' => $id, 'name' => 'Shortener', 'version' => '1.0.0', 'core' => $core]));
        file_put_contents($this->modulesPath.'/'.$id.'/short.php', "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\n".($routes ?: "Route::get('/{code}', fn (string \$code) => 'to '.\$code)->name('go');"));
        file_put_contents($this->modulesPath.'/'.$id.'/src/ModuleServiceProvider.php', <<<PHP
        <?php
        namespace Perysee\\Modules\\{$segment};
        use App\\Modules\\ModuleProvider;
        class ModuleServiceProvider extends ModuleProvider
        {
            public function boot(): void
            {
                \$this->loadShortRoutes(__DIR__.'/../short.php');
            }
        }
        PHP);
    }

    private function enable(string $id): void
    {
        app(ModuleRegistry::class)->enable($id);
        app(ModuleLoader::class)->load();
    }

    public function test_an_enabled_module_answers_on_l_without_a_session(): void
    {
        $this->install('short-ok', 'ShortOk');
        $this->enable('short-ok');

        $response = $this->get('/l/abc1234')->assertOk()->assertSee('to abc1234');
        $this->assertSame([], $response->headers->getCookies(), 'No session, no cookie.');
        $this->assertSame(url('/l/abc1234'), route('short-ok.short.go', ['code' => 'abc1234']));
    }

    public function test_a_disabled_module_has_no_short_route(): void
    {
        $this->install('short-off', 'ShortOff');

        $this->get('/l/abc1234')->assertNotFound();
    }

    public function test_only_a_plain_code_of_six_to_ten_letters_and_digits_is_routed(): void
    {
        $this->install('short-code', 'ShortCode');
        $this->enable('short-code');

        $this->get('/l/abc12')->assertNotFound();
        $this->get('/l/abc1234567x')->assertNotFound();
        $this->get('/l/abc-123')->assertNotFound();
        $this->get('/l/abc1234/more')->assertNotFound();
        $this->get('/l/ABCdef9012')->assertOk();
    }

    public function test_the_core_routes_next_to_l_stay_reachable(): void
    {
        $this->install('short-beside', 'ShortBeside');
        $this->enable('short-beside');

        $this->get('/s/'.str_repeat('a', 40))->assertNotFound();
        $this->get('/p/unknown.gif')->assertOk();
    }

    public function test_a_module_asking_for_short_routes_needs_a_core_that_has_them(): void
    {
        $this->install('short-old', 'ShortOld', core: '0.24.0');
        $this->enable('short-old');

        $this->assertStringContainsString('0.25.0', app(ModuleLoader::class)->failures()['short-old'] ?? '');
        $this->get('/l/abc1234')->assertNotFound();
    }

    public function test_short_routes_are_read_only_and_have_no_other_shape_than_the_code(): void
    {
        $this->install('short-post', 'ShortPost', "Route::post('/{code}', fn () => 'no');");
        $this->install('short-deep', 'ShortDeep', "Route::get('/x/{code}', fn () => 'no');");
        $this->enable('short-post');
        $this->enable('short-deep');

        $failures = app(ModuleLoader::class)->failures();
        $this->assertStringContainsString('GET', $failures['short-post'] ?? '');
        $this->assertStringContainsString('{code}', $failures['short-deep'] ?? '');
        $this->post('/l/abc1234')->assertNotFound();
    }

    public function test_only_one_module_may_hold_l(): void
    {
        $this->install('short-first', 'ShortFirst');
        $this->install('short-second', 'ShortSecond');
        $this->enable('short-first');
        $this->enable('short-second');

        $this->assertStringContainsString('short-first', app(ModuleLoader::class)->failures()['short-second'] ?? '');
        $response = $this->get('/l/abc1234')->assertOk()->assertSee('to abc1234');
        $this->assertSame([], $response->headers->getCookies(), 'No session, no cookie.');
    }
}
