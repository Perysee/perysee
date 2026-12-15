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

namespace App\Http\Controllers;

use App\Licensing\Licensing;
use App\Models\Website;
use App\Modules\Catalog\CatalogException;
use App\Modules\Catalog\CatalogInstaller;
use App\Modules\Catalog\CatalogUpdater;
use App\Modules\Catalog\ModuleCatalog;
use App\Modules\InvalidModuleBundle;
use App\Modules\Module;
use App\Modules\ModuleApi;
use App\Modules\ModuleFailures;
use App\Modules\ModuleInstaller;
use App\Modules\ModuleLoader;
use App\Modules\ModuleRegistry;
use App\Modules\ModuleScope;
use App\Support\Ui;
use App\Updates\AvailableUpdates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Response;
use RuntimeException;

class ModuleController extends Controller
{
    public function index(Request $request, ModuleRegistry $registry, ModuleLoader $loader, ModuleScope $scope, ModuleFailures $failures): Response
    {
        $this->authorizeAdministrator($request);
        $quarantined = $failures->quarantined();
        $loadFailures = $loader->failures();
        $enabled = $registry->enabled();
        $modules = array_map(fn (Module $module): array => [
            'id' => $module->manifest->id,
            'name' => $module->manifest->name,
            'version' => $module->manifest->version,
            'description' => $module->manifest->description,
            'core' => $module->manifest->core,
            'stability' => $module->manifest->stability,
            'enabled' => $module->enabled,
            'compatible' => $module->manifest->isCompatibleWith(config('perysee.version')) && $module->manifest->supportsCurrentApi(),
            'api' => $module->manifest->api,
            'requires' => $module->manifest->requires,
            'missing_dependencies' => array_values(array_filter($module->manifest->requires, fn (string $id): bool => ! isset($enabled[$id]))),
            'dependents' => array_values(array_keys(array_filter($enabled, fn (Module $other): bool => in_array($module->manifest->id, $other->manifest->requires, true)))),
            'failure' => $loadFailures[$module->manifest->id] ?? null,
            'unlicensed' => $loader->unlicensed()[$module->manifest->id] ?? null,
            'quarantine' => $quarantined[$module->manifest->id] ?? null,
            'installed' => $module->installed,
            'scope' => ['all' => $scope->coversAllSites($module->manifest->id), 'count' => count($scope->siteIds($module->manifest->id))],
            'links' => ['update' => route('modules.update', $module->manifest->id, false), 'enable' => route('modules.enable', $module->manifest->id), 'disable' => route('modules.disable', $module->manifest->id), 'settings' => route('modules.settings', $module->manifest->id)],
        ], array_values($registry->all()));
        $invalid = [];
        foreach ($registry->invalid() as $directory => $reason) {
            $invalid[] = ['directory' => $directory, 'reason' => $reason];
        }

        return Ui::render('modules', [
            'installed' => $modules,
            'invalid' => $invalid,
            'path' => config('perysee.modules_path'),
            'modulesEnabled' => (bool) config('perysee.modules_enabled'),
            'moduleApi' => ModuleApi::VERSION,
            'catalog' => $this->catalog(),
            'installer' => [
                'available' => ModuleInstaller::unavailableReason() === null,
                'reason' => ModuleInstaller::unavailableReason(),
                'link' => route('modules.install', [], false),
                'maxMb' => intdiv((int) config('perysee.module_upload_max_kb'), 1024),
            ],
        ]);
    }

    public function settings(Request $request, ModuleRegistry $registry, ModuleLoader $loader, ModuleScope $scope, string $module): Response
    {
        $this->authorizeAdministrator($request);
        $installed = $registry->all()[$module] ?? abort(404);
        $sites = $this->reachableSites($request);
        $visibleIds = $sites->pluck('id')->all();
        $selected = $scope->siteIds($module);
        $shown = array_values(array_intersect($selected, $visibleIds));

        return Ui::render('modules.settings', [
            'module' => [
                'id' => $installed->manifest->id,
                'name' => $installed->manifest->name,
                'version' => $installed->manifest->version,
                'stability' => $installed->manifest->stability,
                'description' => $installed->manifest->description,
                'enabled' => $installed->enabled,
                'installed' => $installed->installed,
                'compatible' => $installed->manifest->isCompatibleWith(config('perysee.version')),
                'failure' => $loader->failures()[$module] ?? null,
                'unlicensed' => $loader->unlicensed()[$module] ?? null,
            ],
            'scope' => ['all' => $scope->coversAllSites($module), 'site_ids' => $shown, 'hidden' => count($selected) - count($shown)],
            'siteChoices' => $sites->map(fn ($site): array => ['id' => $site->id, 'name' => $site->name, 'domain' => $site->domain])->values()->all(),
            'moduleLinks' => ['save' => route('modules.scope', $module), 'back' => route('modules.index')],
        ]);
    }

    /**
     * Sites already selected that this administrator cannot reach are kept untouched: an instance administrator
     * has no implicit access to sites they are not a member of, and must not lose another person's selection.
     */
    public function updateScope(Request $request, ModuleRegistry $registry, ModuleScope $scope, string $module): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        abort_unless(isset($registry->all()[$module]), 404);
        $visibleIds = $this->reachableSites($request)->pluck('id')->all();
        $data = $request->validate([
            'scope' => ['required', Rule::in(['all', 'sites'])],
            'sites' => ['array'],
            'sites.*' => ['integer', Rule::in($visibleIds)],
        ]);
        if ($data['scope'] === 'all') {
            $scope->allowAllSites($module);
        } else {
            $scope->limitTo($module, array_values(array_unique([...array_map('intval', $data['sites'] ?? []), ...array_diff($scope->siteIds($module), $visibleIds)])));
        }

        return redirect()->route('modules.settings', $module)->with('status', 'Availability saved.');
    }

    public function install(Request $request, ModuleInstaller $installer): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        abort_unless(config('perysee.module_uploads'), 403, 'Uploading modules is turned off on this instance.');
        $request->validate(['bundle' => ['required', 'file', 'mimes:zip', 'max:'.(int) config('perysee.module_upload_max_kb')]]);
        try {
            $manifest = $installer->install($request->file('bundle')->getRealPath());
        } catch (InvalidModuleBundle $exception) {
            return redirect()->route('modules.index')->with('error', $exception->getMessage());
        }
        Log::info('A module was installed from an archive.', ['module' => $manifest->id, 'version' => $manifest->version, 'user' => $request->user()->id]);

        return redirect()->route('modules.index')->with('status', "Module {$manifest->name} installed. Enable it to start using it.");
    }

    public function installFromCatalog(Request $request, CatalogInstaller $installer, CatalogUpdater $updater, ModuleRegistry $registry, string $module): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        abort_unless(config('perysee.module_uploads'), 403, 'Installing modules is turned off on this instance.');
        $installed = $registry->all()[$module] ?? null;
        try {
            // An administrator who enabled an experimental module already accepted its risk.
            $manifest = $installed !== null ? $updater->update($module, acceptRisk: true) : $installer->install($module);
        } catch (CatalogException $exception) {
            return redirect()->route('modules.index')->with('error', $exception->getMessage());
        }
        Log::info($installed !== null ? 'A module was updated from the catalog.' : 'A module was installed from the catalog.', ['module' => $manifest->id, 'version' => $manifest->version, 'user' => $request->user()->id]);

        return redirect()->route('modules.index')->with('status', match (true) {
            $installed === null => "Module {$manifest->name} {$manifest->version} installed. Enable it to start using it.",
            $installed->enabled => "Module {$manifest->name} updated to {$manifest->version} and enabled again.",
            default => "Module {$manifest->name} updated to {$manifest->version}. Enable it to apply its database changes and start it.",
        });
    }

    public function refreshCatalog(Request $request, ModuleCatalog $catalog): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        if (! $catalog->enabled()) {
            return redirect()->route('modules.index')->with('error', 'The module catalog is turned off on this instance (PERYSEE_MODULE_CATALOG).');
        }
        $state = $catalog->refresh();
        app(AvailableUpdates::class)->remember();

        return redirect()->route('modules.index')->with($state['error'] === null ? 'status' : 'error', $state['error'] ?? 'Catalog checked.');
    }

    /**
     * What the catalog offers, with the state of each module on this instance and the reason when it cannot be installed.
     *
     * @return array{enabled: bool, checked_at: ?string, error: ?string, links: array{refresh: string}, entries: list<array<string, mixed>>}
     */
    private function catalog(): array
    {
        $catalog = app(ModuleCatalog::class);
        $installer = app(CatalogInstaller::class);
        $registry = app(ModuleRegistry::class);
        $licensing = app(Licensing::class);
        $state = $catalog->enabled() ? $catalog->stored() : ['checked_at' => null, 'error' => null];
        // The schedule checks once a day; the page asks again when the answer is over an hour old, so a version published
        // since then shows. A failed attempt is dated too, so an unreachable catalog is not asked on every visit.
        if ($catalog->enabled() && ($state['checked_at'] === null || Carbon::parse($state['checked_at'])->lt(now()->subHour()))) {
            $state = $catalog->refresh();
            app(AvailableUpdates::class)->remember();
        }
        $entries = [];
        foreach ($catalog->enabled() ? $catalog->entries() : [] as $entry) {
            $installed = $registry->all()[$entry->slug] ?? null;
            ['state' => $name, 'reason' => $reason] = $installer->stateOf($entry, $installed);
            $entries[] = [
                'slug' => $entry->slug,
                'name' => $entry->name,
                'description' => $entry->description,
                'version' => $entry->version,
                'stability' => $entry->stability,
                'tier' => $entry->tier,
                'requiredPlan' => $entry->requiredPlan,
                'included' => $included = ! $entry->isPaid() || $licensing->grants($entry->entitlement),
                // A published paid module this license does not include: the License screen is the way forward.
                'needsLicense' => ! $included && $entry->isDownloadable(),
                'state' => $name,
                'installed' => $installed?->manifest->version,
                'reason' => $reason,
                'link' => route('modules.catalog.install', $entry->slug, false),
            ];
        }

        return [
            'enabled' => $catalog->enabled(),
            'checked_at' => $state['checked_at'],
            'error' => $state['error'],
            'links' => ['refresh' => route('modules.catalog.refresh', [], false)],
            'entries' => $entries,
        ];
    }

    public function update(Request $request, ModuleInstaller $installer, string $module): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        abort_unless(config('perysee.module_uploads'), 403, 'Uploading modules is turned off on this instance.');
        $request->validate(['bundle' => ['required', 'file', 'mimes:zip', 'max:'.(int) config('perysee.module_upload_max_kb')]]);
        try {
            $manifest = $installer->update($request->file('bundle')->getRealPath(), $module);
        } catch (InvalidModuleBundle $exception) {
            return redirect()->route('modules.index')->with('error', $exception->getMessage());
        }
        Log::info('A module was updated from an archive.', ['module' => $manifest->id, 'version' => $manifest->version, 'user' => $request->user()->id]);

        return redirect()->route('modules.index')->with('status', "Module {$manifest->name} updated to {$manifest->version}. Enable it to apply its database changes and start it.");
    }

    public function enable(Request $request, ModuleRegistry $registry, string $module): RedirectResponse
    {
        return $this->change($request, fn () => $registry->enable($module, $request->boolean('accept_risk')), "Module {$module} enabled.");
    }

    public function disable(Request $request, ModuleRegistry $registry, string $module): RedirectResponse
    {
        return $this->change($request, fn () => $registry->disable($module), "Module {$module} disabled.");
    }

    private function change(Request $request, callable $change, string $success): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        try {
            $change();
        } catch (RuntimeException $exception) {
            return redirect()->route('modules.index')->with('error', $exception->getMessage());
        }

        return redirect()->route('modules.index')->with('status', $success);
    }

    /**
     * @return Collection<int, Website>
     */
    private function reachableSites(Request $request)
    {
        return $request->user()->websites()->whereNull('deleting_at')->orderBy('name')->get(['websites.id', 'websites.name', 'websites.domain']);
    }

    private function authorizeAdministrator(Request $request): void
    {
        abort_unless($request->user()->is_admin, 403);
    }
}
