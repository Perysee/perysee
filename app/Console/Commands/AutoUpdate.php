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

namespace App\Console\Commands;

use App\Modules\Catalog\CatalogException;
use App\Modules\Catalog\CatalogUpdater;
use App\Modules\Catalog\ModuleCatalog;
use App\Modules\ModuleRegistry;
use App\Updates\AvailableUpdates;
use App\Updates\ReleaseFeed;
use App\Updates\UpdateNotifier;
use App\Updates\UpdatePolicy;
use App\Updates\UpdateStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * The automatic updates, every quarter of an hour: it reports the outcome of the last update of the Core, then, in the
 * update window and when the setting allows it, asks for the newer Core (the scheduler installs it a minute later, as
 * if an administrator had asked) or updates the modules installed from the catalog, three at most per pass.
 *
 * A version tried once is never tried again without someone asking: a failure does not repeat every quarter of an hour.
 */
class AutoUpdate extends Command
{
    protected $signature = 'perysee:update:auto';

    protected $description = 'Install the newer versions the update settings allow, in the update window';

    /** Modules updated in one pass, so that a pass stays short. */
    private const MODULES_PER_PASS = 3;

    /** The release feed is asked again when its last answer is older than this. */
    private const FEED_HOURS = 26;

    public function handle(UpdatePolicy $policy, UpdateNotifier $notifier): int
    {
        $notifier->reportCoreResult();
        if ($policy->mode() === 'off' || ! $policy->inWindow(Carbon::now())) {
            return self::SUCCESS;
        }
        if ($this->core($policy, $notifier)) {
            return self::SUCCESS;
        }
        $this->modules($policy, $notifier);

        return self::SUCCESS;
    }

    /** Asks for the newer Core when allowed; true when it did. */
    private function core(UpdatePolicy $policy, UpdateNotifier $notifier): bool
    {
        $status = app(UpdateStatus::class);
        $feed = app(ReleaseFeed::class);
        if ($status->managedByImage() || ! $feed->enabled()) {
            return false;
        }
        $checked = $feed->stored()['checked_at'];
        if (! is_string($checked) || Carbon::parse($checked)->lt(Carbon::now()->subHours(self::FEED_HOURS))) {
            $feed->refresh();
            $notifier->announce();
        }
        $release = $feed->available();
        if ($release === null || ! $policy->allows($feed->currentVersion(), $release->version()) || $policy->attempted('core', $release->version())) {
            return false;
        }
        if ($status->requested() !== null || in_array($status->current()['state'], ['running', 'needs_attention'], true)) {
            return false;
        }
        $policy->remember('core', $release->version());
        $status->request($release->tag, 'auto', null);
        Log::info('An automatic update was requested.', ['from' => $feed->currentVersion(), 'to' => $release->version()]);
        $this->info("Update to {$release->version()} requested.");

        return true;
    }

    private function modules(UpdatePolicy $policy, UpdateNotifier $notifier): void
    {
        if (! app(ModuleCatalog::class)->enabled()) {
            return;
        }
        $installed = app(ModuleRegistry::class)->all();
        $done = 0;
        foreach (app(AvailableUpdates::class)->modules() as $id => $module) {
            if ($done >= self::MODULES_PER_PASS) {
                break;
            }
            $experimental = ($installed[$id]->manifest->stability ?? null) === 'experimental';
            // An enabled experimental module needs someone to accept the risk again: it is only announced.
            if (! $module['catalog'] || ($experimental && $module['enabled']) || ! $policy->allows($module['from'], $module['to']) || $policy->attempted('module:'.$id, $module['to'])) {
                continue;
            }
            $policy->remember('module:'.$id, $module['to']);
            $done++;
            try {
                app(CatalogUpdater::class)->update($id);
                Log::info('A module was updated automatically.', ['module' => $id, 'from' => $module['from'], 'to' => $module['to']]);
                $this->info("Module {$id} updated to {$module['to']}.");
                $notifier->reportModule($module['name'], $module['from'], $module['to'], null);
            } catch (CatalogException $exception) {
                Log::warning('An automatic module update failed.', ['module' => $id, 'to' => $module['to'], 'error' => $exception->getMessage()]);
                $this->warn($exception->getMessage());
                $notifier->reportModule($module['name'], $module['from'], $module['to'], $exception->getMessage());
            }
        }
    }
}
