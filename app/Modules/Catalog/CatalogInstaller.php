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

use App\Licensing\Licensing;
use App\Modules\InvalidModuleBundle;
use App\Modules\Manifest;
use App\Modules\Module;
use App\Modules\ModuleApi;
use App\Modules\ModuleInstaller;
use App\Modules\ModuleRegistry;
use App\Updates\PackageVerifier;
use App\Updates\UpdateException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Installs or updates an official module from the catalog. A paid module also needs a license that lists its
 * entitlement; its archive is downloaded from the Perysee API with the installation token, which hands it over only
 * to a license that covers it. Nothing is written to the modules folder until the
 * entry's signature, the archive's SHA-256 and the archive's own manifest all agree with each other; the module is
 * then installed exactly as an uploaded archive is, disabled, with the same checks on the archive's content.
 */
final class CatalogInstaller
{
    public function __construct(
        private readonly ModuleCatalog $catalog,
        private readonly CatalogSignature $signature,
        private readonly ModuleInstaller $installer,
        private readonly ModuleRegistry $registry,
        private readonly PackageVerifier $verifier,
        private readonly Licensing $licensing,
    ) {}

    public function install(string $slug): Manifest
    {
        // The catalog is asked again first: the download address names no version and serves the latest one, so an entry
        // remembered before a release would not match the archive. Unreachable, refresh() keeps the remembered entries.
        $this->catalog->refresh();
        $entry = $this->catalog->entry($slug) ?? throw new CatalogException("Module {$slug} is not in the catalog.");
        if (($reason = $this->refusal($entry)) !== null) {
            throw new CatalogException($reason);
        }

        $file = tempnam(sys_get_temp_dir(), 'perysee-module-');
        if ($file === false) {
            throw new CatalogException('A temporary file could not be created.');
        }
        try {
            file_put_contents($file, $this->download($entry));
            try {
                $this->verifier->assertMatches($file, (string) $entry->sha256);
            } catch (UpdateException $exception) {
                throw new CatalogException($exception->getMessage(), 0, $exception);
            }
            try {
                $found = $this->installer->inspect($file);
                if ($found->id !== $entry->slug || $found->version !== $entry->version) {
                    throw new CatalogException("The archive holds {$found->id} {$found->version}, which does not match the catalog entry {$entry->slug} {$entry->version}.");
                }
                if ($entry->isPaid() && $found->entitlement !== $entry->entitlement) {
                    throw new CatalogException("The archive of {$entry->slug} names the entitlement {$found->entitlement}, not the signed {$entry->entitlement}.");
                }
                $manifest = isset($this->registry->all()[$slug]) ? $this->installer->update($file, $slug) : $this->installer->install($file);
            } catch (InvalidModuleBundle $exception) {
                throw new CatalogException($exception->getMessage(), 0, $exception);
            }
        } finally {
            @unlink($file);
        }
        $this->catalog->recordSource($entry);
        Log::info('A module was installed from the catalog.', ['module' => $entry->slug, 'version' => $entry->version, 'key' => $entry->keyId]);

        return $manifest;
    }

    /**
     * What this entry means for this instance, as the Modules page and the command show it: installed (this version or
     * a newer one), unavailable (with the reason), update (an older version is installed; {@see CatalogUpdater} disables
     * and enables it again) or available.
     *
     * @return array{state: 'installed'|'unavailable'|'update'|'available', reason: ?string}
     */
    public function stateOf(CatalogEntry $entry, ?Module $installed): array
    {
        $refusal = $this->refusal($entry);
        $state = match (true) {
            $installed !== null && version_compare($installed->manifest->version, $entry->version, '>=') => 'installed',
            $refusal !== null => 'unavailable',
            $installed !== null => 'update',
            default => 'available',
        };
        $reason = $state === 'unavailable' ? $refusal : null;

        return ['state' => $state, 'reason' => $reason];
    }

    /**
     * Why this entry cannot be installed here, or null when it can. The signature is checked here too, so an entry
     * that is listed as available is one that will verify.
     */
    public function refusal(CatalogEntry $entry): ?string
    {
        if ($entry->isPaid() && $entry->signatureVersion !== 2) {
            return "Module {$entry->slug} belongs to a paid plan and is not published for licensed download yet.";
        }
        if (! $entry->isDownloadable()) {
            return "Module {$entry->slug} has no published archive yet.";
        }
        if ($entry->api !== ModuleApi::VERSION) {
            return "Module {$entry->slug} was written for module API {$entry->api}, but this Perysee supports module API ".ModuleApi::VERSION.'.';
        }
        if (version_compare((string) config('perysee.version'), $entry->core, '<')) {
            return "Module {$entry->slug} requires Perysee {$entry->core} or later.";
        }
        try {
            $this->signature->verify($entry);
        } catch (CatalogException $exception) {
            return $exception->getMessage();
        }
        if ($entry->isPaid() && ! $this->licensing->grants($entry->entitlement)) {
            $plan = ucfirst($entry->requiredPlan);

            return $this->licensing->status()['state'] === 'valid'
                ? "Module {$entry->slug} is not included in the license of this instance: it needs the {$plan} plan."
                : "Module {$entry->slug} needs a Perysee {$plan} license. Activate the license of this instance in Settings › License.";
        }

        return null;
    }

    private function download(CatalogEntry $entry): string
    {
        $limit = (int) config('perysee.module_upload_max_kb') * 1024;
        try {
            $url = (string) $entry->downloadUrl;
            $headers = ['User-Agent' => 'Perysee/'.config('perysee.version')];
            // Only to the licensing API; Guzzle drops the header when a redirect leaves for another host.
            if ($entry->isPaid() && ($authorization = $this->licensing->authorizationFor($url)) !== null) {
                $headers['Authorization'] = $authorization;
            }
            $response = Http::withHeaders($headers)
                ->withOptions(['allow_redirects' => ['max' => 5, 'protocols' => ['https']]])
                ->timeout(120)->connectTimeout(10)->get($url);
        } catch (ConnectionException) {
            throw new CatalogException("The archive of {$entry->slug} cannot be downloaded from this server.");
        }
        if (! $response->successful()) {
            throw new CatalogException("The archive of {$entry->slug} could not be downloaded (HTTP {$response->status()}).");
        }
        $body = $response->body();
        if (strlen($body) > $limit) {
            throw new CatalogException("The archive of {$entry->slug} is too large (limit ".intdiv($limit, 1048576).' MB).');
        }

        return $body;
    }
}
