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

namespace App\Modules;

use App\Licensing\Licensing;
use App\Modules\Catalog\CatalogSignature;
use App\Modules\Catalog\ModuleCatalog;
use Throwable;

/**
 * Which installed modules need the license of this instance. A module is paid when it was installed from the catalog
 * as a paid module, or when the signed catalog lists its id as paid (an uploaded copy of a paid module). Only a
 * version 2 signature, which covers the plan, can make a module paid. The entitlement checked is the one named in the
 * module's own manifest, which the signed checksum of the archive covers.
 *
 * @internal Not part of the module API: modules must not call it, and it may change in any release.
 */
final class ModuleEntitlements
{
    /** Kept by a copy made with remembering() only: the modules installed from the catalog, and the license status. */
    private bool $remember = false;

    private ?array $sources = null;

    private ?array $status = null;

    public function __construct(
        private readonly ModuleCatalog $catalog,
        private readonly CatalogSignature $signature,
        private readonly Licensing $licensing,
    ) {}

    /** The entitlement this module needs from the license, or null when it is free. */
    public function required(Manifest $manifest): ?string
    {
        $sources = $this->sources ?? $this->catalog->sources();
        if ($this->remember) {
            $this->sources = $sources;
        }
        $source = $sources[$manifest->id] ?? null;
        if (is_array($source) && ($source['requiredPlan'] ?? 'free') !== 'free') {
            return $manifest->entitlement;
        }
        $entry = rescue(fn () => $this->catalog->entry($manifest->id), null, report: false);
        if ($entry === null || ! $entry->isPaid() || $entry->signatureVersion !== 2) {
            return null;
        }
        try {
            $this->signature->verify($entry);
        } catch (Throwable) {
            return null;
        }

        return $manifest->entitlement;
    }

    /** Whether the module may be enabled and loaded now. */
    public function allows(Manifest $manifest): bool
    {
        $entitlement = $this->required($manifest);

        if ($entitlement === null) {
            return true;
        }
        $status = $this->status ?? $this->licensing->status();
        if ($this->remember) {
            $this->status = $status;
        }

        return $status['state'] === 'valid' && in_array($entitlement, $status['entitlements'], true);
    }

    /**
     * A copy that reads the license and the catalog sources once, for checking many modules in a row (the boot).
     * Never kept: an activation or an installation in the same request must be seen by the next check.
     */
    public function remembering(): self
    {
        $copy = clone $this;
        $copy->remember = true;
        $copy->sources = null;
        $copy->status = null;

        return $copy;
    }
}
