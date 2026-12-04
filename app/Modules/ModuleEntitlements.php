<?php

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
    public function __construct(
        private readonly ModuleCatalog $catalog,
        private readonly CatalogSignature $signature,
        private readonly Licensing $licensing,
    ) {}

    /** The entitlement this module needs from the license, or null when it is free. */
    public function required(Manifest $manifest): ?string
    {
        $source = $this->catalog->sources()[$manifest->id] ?? null;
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

        return $entitlement === null || $this->licensing->grants($entitlement);
    }
}
