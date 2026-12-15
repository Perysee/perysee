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

namespace App\Modules\Catalog;

use App\Modules\Manifest;
use App\Modules\ModuleRegistry;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Updates an installed module to the catalog version in one step: an enabled module is disabled, updated (its files,
 * with a backup of the previous ones) and enabled again, which applies the migrations of the new version.
 *
 * If the download or the checks fail, the previous version is enabled again. If the new version cannot be enabled,
 * it stays disabled and the error says so: nothing half-started keeps running.
 */
final class CatalogUpdater
{
    public function __construct(private readonly ModuleRegistry $registry, private readonly CatalogInstaller $installer) {}

    /**
     * @throws CatalogException
     */
    public function update(string $slug, bool $acceptRisk = false): Manifest
    {
        $module = $this->registry->all()[$slug] ?? throw new CatalogException("Module {$slug} is not installed.");
        $wasEnabled = $module->enabled;
        if ($wasEnabled) {
            try {
                $this->registry->disable($slug);
            } catch (RuntimeException $exception) {
                throw new CatalogException($exception->getMessage(), 0, $exception);
            }
        }
        try {
            $manifest = $this->installer->install($slug);
        } catch (CatalogException $exception) {
            if ($wasEnabled) {
                $this->enableAgain($slug, $acceptRisk);
            }
            throw $exception;
        }
        if ($wasEnabled) {
            try {
                $this->registry->enable($slug, $acceptRisk);
            } catch (Throwable $exception) {
                throw new CatalogException("Module {$manifest->name} was updated to {$manifest->version} but could not be enabled again: {$exception->getMessage()} It stays disabled.", 0, $exception);
            }
        }

        return $manifest;
    }

    private function enableAgain(string $slug, bool $acceptRisk): void
    {
        try {
            $this->registry->enable($slug, $acceptRisk);
        } catch (Throwable $exception) {
            Log::warning("Module {$slug} could not be enabled again after a failed update: ".$exception->getMessage());
        }
    }
}
