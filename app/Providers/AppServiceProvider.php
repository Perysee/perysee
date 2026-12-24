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

namespace App\Providers;

use App\Analytics\Reporting\ReportCache;
use App\Mail\Outbox\MailTypes;
use App\Modules\Catalog\CatalogSignature;
use App\Modules\Catalog\ModuleCatalog;
use App\Modules\Events\DomainEvents;
use App\Modules\ModuleExtensions;
use App\Modules\ModuleFailures;
use App\Modules\ModuleLoader;
use App\Modules\ModuleRegistry;
use App\Modules\ModuleScope;
use App\Modules\ModuleSettings;
use App\Modules\Notifications\NotificationChannels;
use App\Modules\Reports\ReportSources;
use App\Support\Apcu\ApcuCoordination;
use App\Support\Apcu\ApcuProbe;
use App\Support\Apcu\ApcuStore;
use App\Support\Apcu\NativeApcuStore;
use App\Support\CacheCoordination;
use App\Support\Coordination;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request: it remembers the comparison of the page it serves, so that its blocks do not each compute it.
        $this->app->scoped(\App\Analytics\Reporting\RowTrends::class);
        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(ModuleLoader::class);
        $this->app->singleton(ModuleFailures::class);
        $this->app->singleton(ModuleCatalog::class);
        $this->app->singleton(CatalogSignature::class, fn (): CatalogSignature => CatalogSignature::fromFile((string) config('perysee.module_catalog.keys_path')));
        $this->app->singleton(ModuleExtensions::class);
        $this->app->singleton(ModuleSettings::class);
        $this->app->singleton(ModuleScope::class);
        // Module events and extension registries (ADR 005).
        $this->app->singleton(DomainEvents::class);
        $this->app->singleton(NotificationChannels::class);
        $this->app->singleton(MailTypes::class);
        $this->app->singleton(ReportSources::class);
        // A module may rebind this before its first use. The default counts in APCu once it is proved shared by the PHP
        // processes, so that collecting writes nothing to the disk; otherwise it keeps the state in the application cache.
        $this->app->singleton(ApcuStore::class, NativeApcuStore::class);
        $this->app->singleton(Coordination::class, fn ($app): Coordination => $app->make(ApcuProbe::class)->shared()
            ? new ApcuCoordination($app->make(ApcuStore::class))
            : new CacheCoordination);
        // What a request read about the report versions and the waiting events is forgotten with the request.
        $this->app->scoped(ReportCache::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        app()->setLocale('en');
        $this->namedLimiters();
        // A process that serves several requests (the tests, Octane) reads the versions and the waiting events again for each.
        Event::listen(RequestHandled::class, fn () => $this->app->forgetInstance(ReportCache::class));
        if (! app()->environment('local', 'testing')) {
            config(['session.secure' => true]);
        }
        if ($this->app->runningInConsole() || ! request()->is('up')) {
            // Once the application has booted, a module provider is registered and booted inside the loader's own try/catch.
            $this->app->booted(fn () => $this->app->make(ModuleLoader::class)->load());
        }
    }

    /**
     * Every route limiter has a name: an unnamed throttle:N,M keeps one counter per user for all the routes that use it.
     * Routes that shared a counter before still share it (one name); the counter is the user, or the address of a guest.
     */
    private function namedLimiters(): void
    {
        $limits = [
            'two-factor-challenge' => 30,
            'instance-updates' => 6,
            'journey-reports' => 30,
            // Browsing Journeys: far above quick navigation, still a bound on the reports a user can queue.
            'journey-pages' => 240,
            'mail-test' => 5,
            'license' => 6,
            'site-favicon' => 120,
            'tracker-probe' => 6,
            // The live test of the first-site guide asks every 5 seconds: room for two open tabs.
            'onboarding-status' => 24,
            'account-security' => 10,
            // A screen that could not load, sent to the log: enough for a bad minute, never a flood.
            'client-errors' => 10,
            // The WordPress server trading its connection code.
            'plugin-connect' => 10,
        ];
        foreach ($limits as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute($perMinute)->by((string) ($request->user()?->getAuthIdentifier() ?: $request->ip())));
        }
    }
}
