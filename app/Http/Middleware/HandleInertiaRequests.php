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

namespace App\Http\Middleware;

use App\Analytics\AdminAttention;
use App\Analytics\Diagnostics\SiteActivity;
use App\Analytics\InstanceHealth;
use App\Models\User;
use App\Models\Website;
use App\Modules\ModuleExtensions;
use App\Modules\ModuleLoader;
use App\Modules\ModuleRegistry;
use App\Modules\ModuleScope;
use App\Support\SiteRole;
use App\Support\Ui;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'inertia';

    public function share(Request $request): array
    {
        // A public share page is anonymous: it gets nothing about accounts, sites, navigation or modules.
        if (str_starts_with((string) $request->route()?->getName(), 'share.')) {
            return [
                'errors' => parent::share($request)['errors'],
                'currentUrl' => $request->getBaseUrl().$request->getPathInfo(),
                'assets' => ['logo' => asset('logo.svg'), 'favicon' => asset('favicon.svg').'?v=5', 'world' => asset('maps/world.json'), 'brands' => asset('brands')],
                'flash' => ['status' => null, 'warning' => null, 'error' => null],
                // Only the brand of the shared site, so a client's report wears the client's brand.
                'branding' => fn () => app(ModuleExtensions::class)->branding($this->currentSite($request)),
            ];
        }
        $user = $request->user();
        $links = [];
        foreach (['sites.index', 'sites.create', 'sites.store', 'dashboard', 'login', 'login.store', 'logout', 'password.edit', 'password.update', 'health', 'health.audit', 'health.update', 'health.storage', 'health.storage.budget', 'health.storage.agreement', 'health.geolocation', 'health.updates.check', 'health.updates.request', 'settings', 'settings.data', 'settings.updates', 'settings.updates.policy', 'settings.mail', 'settings.mail.test', 'settings.license', 'settings.license.refresh', 'install', 'install.unlock', 'install.database', 'install.administrator'] as $name) {
            $links[$name] = route($name);
        }
        $links['modules'] = route('modules.index');
        $links['client-errors'] = $user ? route('client-errors') : null;
        $links['pixels'] = $user && ! $user->isPortalOnly() ? route('pixels') : null;
        // The client portal has no site creation and no dashboard of its own: its home is the list of its sites.
        if ($user?->isPortalOnly()) {
            $links['sites.create'] = $links['sites.store'] = null;
            $links['dashboard'] = $links['sites.index'];
        }
        // two-factor: entries of the account menu and of the administration sidebar
        $links['account.security'] = route('account.security');
        $links['settings.security'] = route('settings.security');

        return [...parent::share($request),
            'currentUrl' => $request->getBaseUrl().$request->getPathInfo(),
            'assets' => ['logo' => asset('logo.svg'), 'favicon' => asset('favicon.svg').'?v=5', 'world' => asset('maps/world.json'), 'brands' => asset('brands')],
            // portal: only a client of their sites, so the shell is the lighter one (ADR 017).
            'auth' => $user ? [...$user->only(['id', 'name', 'email']), 'is_admin' => (bool) $user->is_admin, 'portal' => $user->isPortalOnly()] : null,
            'navigation' => fn () => $user ? $this->navigation($user) : [],
            'consolidatedAt' => fn () => $user ? app(InstanceHealth::class)->get('aggregate_success') : null,
            'instanceTimezone' => config('app.timezone'),
            'adminAttention' => fn () => app(AdminAttention::class)->for($request) !== [],
            // How many things need an administrator's attention: the bar says "1 issue", "2 issues".
            'adminIssues' => fn () => count(app(AdminAttention::class)->for($request)),
            // Newer versions of the Core and of the installed modules, for the badge of the bar: administrators only.
            'adminUpdates' => fn () => app(AdminAttention::class)->updates($request),
            'links' => Ui::relativize($links),
            'branding' => fn () => app(ModuleExtensions::class)->branding($this->currentSite($request) ?? $this->portalSite($user)),
            'modules' => fn () => $user && ! $user->isPortalOnly() ? [
                'navigation' => Ui::relativize($this->moduleNavigation($request, $user)),
                'data' => Ui::relativize(app(ModuleExtensions::class)->data($request, $this->currentSite($request))),
                'active' => $this->activeModules($this->currentSite($request)),
                'scripts' => $this->moduleAssets('module.js'),
                'styles' => $this->moduleAssets('module.css'),
            ] : ['navigation' => ['workspace' => [], 'admin' => [], 'site' => []], 'data' => [], 'active' => [], 'scripts' => [], 'styles' => []],
            'docsUrl' => rtrim(config('perysee.docs_url'), '/'),
            'repositoryUrl' => rtrim(config('perysee.repository_url'), '/'),
            'flash' => ['status' => fn () => $request->session()->get('status'), 'warning' => fn () => $request->session()->get('warning'), 'error' => fn () => $request->session()->get('error')],
        ];
    }

    /** @return list<array{id: int, name: string, domain: string, url: string, favicon_url: string, state: ?string}> */
    private function navigation(User $user): array
    {
        $sites = $user->websites()->whereNull('deleting_at')->orderBy('name')->limit(50)->get();
        $states = SiteActivity::states($sites->toBase());

        $extensions = app(ModuleExtensions::class);

        // The reports modules add to each site let the command palette reach them from outside the site; like the
        // site menus, only for a member who sees its setup (not a client).
        return $sites->map(fn (Website $site): array => [
            'id' => $site->id,
            'name' => $site->name,
            'domain' => $site->domain,
            'url' => route('sites.show', $site, false),
            'favicon_url' => route('sites.favicon', $site, false),
            'state' => $states[$site->id],
            'reports' => SiteRole::of($site->pivot->role)?->can('seeSetup') ? $extensions->siteReports($site) : [],
        ])->values()->all();
    }

    /** The module entries of the menus; those of a site only for a member who sees its setup (not a client). */
    private function moduleNavigation(Request $request, User $user): array
    {
        $site = $this->currentSite($request);
        $navigation = app(ModuleExtensions::class)->navigation((bool) $user->is_admin, $site);
        if ($site !== null && ! $user->can('seeSetup', $site)) {
            $navigation['site'] = [];
        }

        return $navigation;
    }

    /** Outside a site, a client of the portal sees the brand of their first site, by name: their agency's client brand. */
    private function portalSite(?User $user): ?Website
    {
        return $user?->isPortalOnly() ? $user->websites()->whereNull('deleting_at')->orderBy('name')->first() : null;
    }

    private function currentSite(Request $request): ?Website
    {
        // A public share link names its site through ResolveShareLink, so the page wears the brand of that site.
        $site = $request->route('website') ?? $request->attributes->get('share_site');

        return $site instanceof Website ? $site : null;
    }

    /**
     * Enabled modules that loaded and are active for the site being viewed, or for the instance when there is none.
     *
     * @return list<string>
     */
    private function activeModules(?Website $site): array
    {
        $failures = app(ModuleLoader::class)->failures();
        $scope = app(ModuleScope::class);

        return array_values(array_filter(
            array_keys(app(ModuleRegistry::class)->enabled()),
            fn (string $id): bool => ! isset($failures[$id]) && $scope->isActiveFor($id, $site),
        ));
    }

    /**
     * URLs of a compiled file for every enabled module that loaded successfully and ships it.
     *
     * @return list<string>
     */
    private function moduleAssets(string $file): array
    {
        if (! config('perysee.modules_enabled')) {
            return [];
        }
        $failures = app(ModuleLoader::class)->failures();
        $urls = [];
        foreach (app(ModuleRegistry::class)->enabled() as $id => $module) {
            if (! isset($failures[$id]) && is_file($module->path.'/dist/'.$file)) {
                // The content hash keeps the address in step with the file: the browser caches it for a year.
                $urls[] = route('modules.assets', [$id, $file]).'?v='.$module->manifest->version.'-'.substr(md5_file($module->path.'/dist/'.$file), 0, 8);
            }
        }

        return $urls;
    }
}
