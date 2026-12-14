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

namespace App\Updates;

use App\Analytics\InstanceHealth;
use App\Modules\Catalog\CatalogInstaller;
use App\Modules\Catalog\ModuleCatalog;
use App\Modules\ModuleRegistry;

/**
 * The newer versions this instance could install now, from what the last checks remembered: nothing is fetched here.
 * The Core from the release feed, the modules from the catalog (a newer entry that this instance accepts).
 */
final class AvailableUpdates
{
    /** What the last checks found, kept for the badge of the bar (read with the attention list, no query more). */
    public const STATE = 'update_summary';

    public function __construct(
        private readonly ReleaseFeed $feed,
        private readonly ModuleCatalog $catalog,
        private readonly ModuleRegistry $registry,
        private readonly CatalogInstaller $installer,
    ) {}

    public function core(): ?ReleaseInfo
    {
        return $this->feed->enabled() ? $this->feed->available() : null;
    }

    /**
     * Installed modules with a newer version in the catalog, by module id.
     *
     * @return array<string, array{name: string, from: string, to: string, enabled: bool, catalog: bool}>
     */
    public function modules(): array
    {
        if (! $this->catalog->enabled()) {
            return [];
        }
        $installed = $this->registry->all();
        $sources = $this->catalog->sources();
        $updates = [];
        foreach ($this->catalog->entries() as $entry) {
            $module = $installed[$entry->slug] ?? null;
            if ($module === null || $this->installer->stateOf($entry, $module)['state'] !== 'update') {
                continue;
            }
            $updates[$entry->slug] = [
                'name' => $module->manifest->name,
                'from' => $module->manifest->version,
                'to' => $entry->version,
                'enabled' => $module->enabled,
                // Only a module that came from the catalog is updated without anyone asking.
                'catalog' => isset($sources[$entry->slug]),
            ];
        }
        ksort($updates);

        return $updates;
    }

    /** Keeps what the checks just found for the badge: called after the release feed or the catalog is asked again. */
    public function remember(): void
    {
        app(InstanceHealth::class)->put(self::STATE, [
            'core' => $this->core()?->version(),
            'modules' => array_map(fn (array $module): string => $module['to'], $this->modules()),
        ]);
    }

    /**
     * What the badge shows, from the kept summary. A version installed since (by hand or automatically) no longer
     * counts: the Core is compared with this version, the modules with the installed ones.
     *
     * @return array{core: ?string, modules: int}
     */
    public function fromSummary(mixed $summary): array
    {
        $summary = is_array($summary) ? $summary : [];
        $core = is_string($summary['core'] ?? null) && Version::isValid($summary['core']) && Version::isNewer($summary['core'], (string) config('perysee.version')) ? Version::normalize($summary['core']) : null;
        $installed = $this->registry->all();
        $modules = 0;
        foreach (is_array($summary['modules'] ?? null) ? $summary['modules'] : [] as $id => $version) {
            $module = $installed[$id] ?? null;
            if ($module !== null && is_string($version) && version_compare($module->manifest->version, $version, '<')) {
                $modules++;
            }
        }

        return ['core' => $core, 'modules' => $modules];
    }
}
