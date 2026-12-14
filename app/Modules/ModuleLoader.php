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

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * @internal Not part of the module API: modules must not call it, and it may change in any release.
 */
final class ModuleLoader
{
    /** @var array<string, string> */
    private array $failures = [];

    /** @var array<string, true> */
    private array $loaded = [];

    /** @var array<string, string> */
    private array $unlicensed = [];

    public function __construct(private Application $app, private ModuleRegistry $registry) {}

    /**
     * Registers the autoloader and service provider of every enabled module.
     * A failing module is reported and skipped: it must never stop the core or the collector.
     */
    public function load(): void
    {
        if (! config('perysee.modules_enabled')) {
            return;
        }
        // The license and the catalog sources are read once for all the modules of this boot.
        $entitlements = null;
        foreach ($this->registry->enabled() as $id => $module) {
            if (isset($this->loaded[$id])) {
                continue;
            }
            $this->loaded[$id] = true;
            if (($reason = $this->licenseRefusal($module, $entitlements)) !== null) {
                // Not a failure: the module is kept, enabled, with its data, and loads again once the license covers it.
                $this->unlicensed[$id] = $reason;

                continue;
            }
            try {
                $this->autoload($module);
                $provider = 'Perysee\\Modules\\'.$module->manifest->namespaceSegment().'\\ModuleServiceProvider';
                if (! class_exists($provider)) {
                    throw new InvalidManifest("Module {$id} has no {$provider} class.");
                }
                $this->app->register(is_subclass_of($provider, ModuleProvider::class) ? new $provider($this->app, $module) : $provider);
            } catch (Throwable $exception) {
                $this->failures[$id] = $exception->getMessage();
                Log::warning("Module {$id} could not be loaded.", ['exception' => $exception]);
                app(ModuleFailures::class)->report($id, $exception, 'loading');
            }
        }
    }

    /**
     * Paid modules that are enabled but not loaded because the license does not include them, with the reason.
     *
     * @return array<string, string>
     */
    public function unlicensed(): array
    {
        return $this->unlicensed;
    }

    /** Why the license keeps this module from loading, or null. Reading the license never stops the boot. */
    private function licenseRefusal(Module $module, ?ModuleEntitlements &$entitlements): ?string
    {
        try {
            $entitlements ??= app(ModuleEntitlements::class)->remembering();

            return $entitlements->allows($module->manifest)
                ? null
                : 'The license of this instance does not include this module.';
        } catch (Throwable $exception) {
            Log::warning("The license could not be read; module {$module->manifest->id} is not loaded.", ['exception' => $exception]);

            return 'The license of this instance could not be read.';
        }
    }

    /**
     * Load errors by module id.
     *
     * @return array<string, string>
     */
    public function failures(): array
    {
        return $this->failures;
    }

    private function autoload(Module $module): void
    {
        $prefix = 'Perysee\\Modules\\'.$module->manifest->namespaceSegment().'\\';
        $source = $module->path.'/src/';
        spl_autoload_register(static function (string $class) use ($prefix, $source): void {
            if (! str_starts_with($class, $prefix)) {
                return;
            }
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            if (preg_match('/^[A-Za-z0-9_\/]+$/D', $relative) && is_file($source.$relative.'.php')) {
                require $source.$relative.'.php';
            }
        });
    }
}
