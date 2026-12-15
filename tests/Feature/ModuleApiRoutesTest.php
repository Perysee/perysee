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
use App\Models\ApiToken;
use App\Models\User;
use App\Models\Website;
use App\Modules\ModuleExtensions;
use App\Modules\ModuleLoader;
use App\Modules\ModuleRegistry;
use App\Modules\ModuleScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModuleApiRoutesTest extends TestCase
{
    use RefreshDatabase;

    private string $modulesPath;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->modulesPath = $this->installationDirectory.'/modules';
        mkdir($this->modulesPath);
        config(['perysee.modules_path' => $this->modulesPath, 'perysee.version' => '0.14.0']);
        app()->forgetInstance(ModuleRegistry::class);
        app()->forgetInstance(ModuleLoader::class);
        app()->forgetInstance(ModuleScope::class);
        app()->forgetInstance(ModuleExtensions::class);
        $this->site = Website::factory()->create(['tracking_mode' => 'sessions']);
    }

    /** Ids are unique per test: a provider class cannot be declared twice in one process. */
    private function install(string $id, string $segment, string $routes, string $core = '0.14.0'): void
    {
        File::ensureDirectoryExists($this->modulesPath.'/'.$id.'/src');
        file_put_contents($this->modulesPath.'/'.$id.'/module.json', json_encode(['id' => $id, 'name' => 'Reporter', 'version' => '1.0.0', 'core' => $core]));
        file_put_contents($this->modulesPath.'/'.$id.'/api.php', "<?php\n\nuse App\\Modules\\Api\\ModuleApiRoutes;\nuse Illuminate\\Http\\Request;\nuse Illuminate\\Support\\Facades\\Route;\n\n".$routes);
        file_put_contents($this->modulesPath.'/'.$id.'/src/ModuleServiceProvider.php', <<<PHP
        <?php
        namespace Perysee\\Modules\\{$segment};
        use App\\Modules\\ModuleProvider;
        class ModuleServiceProvider extends ModuleProvider
        {
            public function boot(): void
            {
                \$this->loadApiRoutes(__DIR__.'/../api.php');
            }
        }
        PHP);
        app(ModuleRegistry::class)->enable($id);
        app(ModuleLoader::class)->load();
    }

    private function siteRoute(): string
    {
        return "Route::get('/summary', fn (Request \$request) => ['site' => ModuleApiRoutes::site(\$request)->id])->name('summary');";
    }

    /** @param list<string> $scopes */
    private function bearer(array $scopes, ?Website $site = null): array
    {
        return ['Authorization' => 'Bearer '.ApiToken::issue($site ?? $this->site, null, 'Module', $scopes, 60, null)[1]];
    }

    public function test_a_token_with_the_module_scope_reads_its_routes_for_its_own_site(): void
    {
        $this->install('api-summary', 'ApiSummary', $this->siteRoute());

        $this->getJson('/api/v1/modules/api-summary/summary', $this->bearer(['module:api-summary']))
            ->assertOk()
            ->assertExactJson(['site' => $this->site->id])
            ->assertHeader('X-RateLimit-Limit', '60');
    }

    public function test_a_token_without_the_module_scope_is_refused_with_the_scope_it_needs(): void
    {
        $this->install('api-scoped', 'ApiScoped', $this->siteRoute());

        $this->getJson('/api/v1/modules/api-scoped/summary', $this->bearer(['overview']))
            ->assertForbidden()
            ->assertJsonPath('error.code', 'insufficient_scope')
            ->assertJsonPath('error.details.required', 'module:api-scoped');
        // A scope for another module opens nothing here.
        $this->getJson('/api/v1/modules/api-scoped/summary', $this->bearer(['module:other']))->assertForbidden();
    }

    public function test_no_token_gets_the_error_shape_of_the_api(): void
    {
        $this->install('api-anon', 'ApiAnon', $this->siteRoute());

        $this->getJson('/api/v1/modules/api-anon/summary')->assertUnauthorized()->assertJsonPath('error.code', 'invalid_token');
    }

    public function test_a_module_not_active_for_the_site_of_the_token_answers_not_found(): void
    {
        $this->install('api-limited', 'ApiLimited', $this->siteRoute());
        $other = Website::factory()->create();
        app(ModuleScope::class)->limitTo('api-limited', [$other->id]);

        $this->getJson('/api/v1/modules/api-limited/summary', $this->bearer(['module:api-limited']))
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_a_disabled_module_has_no_api_routes(): void
    {
        $this->install('api-off', 'ApiOff', $this->siteRoute());
        app(ModuleRegistry::class)->disable('api-off');
        app()->forgetInstance(ModuleScope::class);

        $this->getJson('/api/v1/modules/api-off/summary', $this->bearer(['module:api-off']))->assertNotFound();
    }

    public function test_a_module_api_is_read_only(): void
    {
        $this->install('api-writer', 'ApiWriter', $this->siteRoute()."\nRoute::post('/notes', fn () => ['created' => true])->name('notes');");

        $this->assertStringContainsString('read-only', app(ModuleLoader::class)->failures()['api-writer'] ?? '');
        // The file is refused whole: not even its GET route is served.
        $this->postJson('/api/v1/modules/api-writer/notes', [], $this->bearer(['module:api-writer']))->assertNotFound();
        $this->getJson('/api/v1/modules/api-writer/summary', $this->bearer(['module:api-writer']))->assertNotFound();
    }

    public function test_a_module_api_needs_a_core_that_has_it(): void
    {
        $this->install('api-old', 'ApiOld', $this->siteRoute(), core: '0.13.0');

        $this->assertStringContainsString('0.14.0', app(ModuleLoader::class)->failures()['api-old'] ?? '');
    }

    public function test_the_module_scope_is_offered_and_accepted_only_for_a_module_with_an_api_active_on_the_site(): void
    {
        $this->install('api-offered', 'ApiOffered', $this->siteRoute());
        $owner = User::factory()->create();
        $this->site->members()->attach($owner, ['role' => 'owner']);

        $this->actingAs($owner)->get('/sites/'.$this->site->id.'/api-tokens')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('scopeOptions', fn ($options) => in_array('module:api-offered', collect($options)->all(), true)));
        $this->post('/sites/'.$this->site->id.'/api-tokens', ['scopes' => ['module:api-offered'], 'rate_per_minute' => 60])->assertRedirect();
        $this->assertSame(['module:api-offered'], ApiToken::query()->latest('id')->value('scopes'));

        $this->post('/sites/'.$this->site->id.'/api-tokens', ['scopes' => ['module:unknown'], 'rate_per_minute' => 60])->assertSessionHasErrors('scopes.0');
        app(ModuleScope::class)->limitTo('api-offered', [Website::factory()->create()->id]);
        $this->post('/sites/'.$this->site->id.'/api-tokens', ['scopes' => ['module:api-offered'], 'rate_per_minute' => 60])->assertSessionHasErrors('scopes.0');
    }
}
