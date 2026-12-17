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

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsureModuleActiveForSite;
use App\Http\Middleware\EnsureModuleApiAccess;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\ResolveApiToken;
use App\Mail\Outbox\MailTypes;
use App\Mail\Outbox\QueuedMail;
use App\Models\Website;
use App\Modules\Api\ModuleApiRoutes;
use App\Modules\Contracts\DomainEvent;
use App\Modules\Contracts\NotificationChannel;
use App\Modules\Contracts\ReportSource;
use App\Modules\Events\DomainEvents;
use App\Modules\Notifications\NotificationChannels;
use App\Modules\Reports\ReportSources;
use Closure;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base class of a module's ModuleServiceProvider.
 *
 * @api Part of module API 1: protected methods below keep their meaning until the API version changes.
 */
abstract class ModuleProvider extends ServiceProvider
{
    public function __construct($app, protected Module $module)
    {
        parent::__construct($app);
    }

    /**
     * Routes are served under /modules/{id}, for signed-in users (who must have a second factor when the instance requires one), with route names prefixed by "{id}.".
     */
    protected function loadModuleRoutes(string $file): void
    {
        $id = $this->module->manifest->id;
        Route::middleware(['web', EnsureInstalled::class, 'auth', RequireTwoFactor::class, EnsureModuleActiveForSite::class.':'.$id])
            ->prefix('modules/'.$id)
            ->name($id.'.')
            ->group($file);
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
    }

    /**
     * Read-only routes for API clients, served under /api/v1/modules/{id} with the errors, rate limit and CORS of the
     * API. A request needs a site token with the scope "module:{id}" (offered when the token is created, for a module
     * active on its site); read its site with {@see ModuleApiRoutes::site()}. Only GET routes are
     * accepted: a file that declares another method refuses to load and the module is reported as failing.
     *
     * Available from the Perysee release in {@see ModuleApi::MODULE_API_SINCE}: `module.json` must require it in "core".
     */
    protected function loadApiRoutes(string $file): void
    {
        $id = $this->module->manifest->id;
        if (version_compare($this->module->manifest->core, ModuleApi::MODULE_API_SINCE, '<')) {
            throw new InvalidManifest("Module {$id} serves API routes, which need Perysee ".ModuleApi::MODULE_API_SINCE.' or later: set "core" to at least that version in module.json.');
        }
        $this->ensureReadOnly($id, $file);
        Route::middleware([ResolveApiToken::class, EnsureModuleApiAccess::class.':'.$id])
            ->prefix('api/v1/modules/'.$id)
            ->name('api.v1.modules.'.$id.'.')
            ->group($file);
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
        $this->app->make(ModuleExtensions::class)->api($id);
    }

    /**
     * Reads the routes of $file into a router of its own first, so that a refused file adds no route at all.
     *
     * @return list<\Illuminate\Routing\Route>
     */
    private function probeRoutes(string $file): array
    {
        $real = Route::getFacadeRoot();
        $probe = new Router($this->app->make('events'), $this->app);
        Route::swap($probe);
        try {
            $probe->group([], $file);
        } finally {
            Route::swap($real);
        }

        return array_values($probe->getRoutes()->getRoutes());
    }

    private function ensureReadOnly(string $id, string $file): void
    {
        foreach ($this->probeRoutes($file) as $route) {
            if (array_diff($route->methods(), ['GET', 'HEAD']) !== []) {
                throw new InvalidManifest("Module {$id} declares {$route->uri()} for ".implode(', ', $route->methods()).': the API of a module is read-only (GET).');
            }
        }
    }

    /**
     * Routes that need no session, served under /modules/{id}/public, such as an image shown on the sign-in page.
     */
    protected function loadPublicRoutes(string $file): void
    {
        $id = $this->module->manifest->id;
        Route::middleware(['web', EnsureInstalled::class])
            ->prefix('modules/'.$id.'/public')
            ->name($id.'.public.')
            ->group($file);
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
    }

    /**
     * The short address of a link: the routes of $file answer on /l/{code}, with no session, for a code of 6 to 10
     * letters and digits. The file declares one GET route, `Route::get('/{code}', …)`, named for example "go": its
     * full name is "{id}.short.go". Only one module can hold /l: the first one active keeps it and a second one is
     * reported as failing. Keep the answer free of cookies and cache, and check the destination again at each call.
     *
     * Available from the Perysee release in {@see ModuleApi::SHORT_ROUTES_SINCE}: `module.json` must require it in "core".
     */
    protected function loadShortRoutes(string $file): void
    {
        $id = $this->module->manifest->id;
        if (version_compare($this->module->manifest->core, ModuleApi::SHORT_ROUTES_SINCE, '<')) {
            throw new InvalidManifest("Module {$id} serves short routes, which need Perysee ".ModuleApi::SHORT_ROUTES_SINCE.' or later: set "core" to at least that version in module.json.');
        }
        foreach ($this->probeRoutes($file) as $route) {
            if (array_diff($route->methods(), ['GET', 'HEAD']) !== []) {
                throw new InvalidManifest("Module {$id} declares {$route->uri()} for ".implode(', ', $route->methods()).': a short route answers GET only.');
            }
            if ($route->uri() !== '{code}') {
                throw new InvalidManifest("Module {$id} declares {$route->uri()}: a short route is Route::get('/{code}', …) and nothing else.");
            }
        }
        $holder = $this->app->make(ModuleExtensions::class)->claimShort($id);
        if ($holder !== null) {
            throw new InvalidManifest("Module {$id} asks for /l, which module {$holder} already holds.");
        }
        // Outside the web group, as the collector and the pixels: no session, so no cookie on the answer.
        Route::middleware([EnsureInstalled::class])
            ->prefix('l')
            ->name($id.'.short.')
            ->where(['code' => '[A-Za-z0-9]{6,10}'])
            ->group($file);
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
    }

    /**
     * Adds an entry to an existing navigation zone: "workspace", "admin" or "site". $route is the full route name; a "site" route receives the current site as its parameter.
     * $place says where a site entry shows: "reports" beside the report menus, "manage" in the Manage menu, "email",
     * "traffic", "audience" or "behavior" at the end of that report menu (Core 0.25 for "email", 0.26 for the others),
     * "modules" (the default) in the Modules menu.
     * A Core older than 0.20 ignores it and lists the entry under Modules, and so does one that does not know the place.
     * $keywords help the command palette find the entry (other languages, synonyms): at most 8 words of 40 characters.
     * A Core older than 0.23 ignores them.
     *
     * @param  list<string>  $keywords
     */
    protected function addNavigation(string $zone, string $label, string $icon, string $route, string $place = 'modules', array $keywords = []): void
    {
        $this->app->make(ModuleExtensions::class)->addNavigation($this->module->manifest->id, $zone, $label, $icon, $route, $place, $keywords);
    }

    /**
     * Registers scheduled tasks. They exist only while the module is enabled.
     *
     * @param  Closure(Schedule): void  $callback
     */
    protected function schedule(Closure $callback): void
    {
        $this->callAfterResolving(Schedule::class, $callback);
    }

    /**
     * Data for this module's screens and slots, available to signed-in users as modules.data.{id}.
     *
     * @param  Closure(Request): array<string, mixed>  $resolver
     */
    protected function shareData(Closure $resolver): void
    {
        $this->app->make(ModuleExtensions::class)->shareData($this->module->manifest->id, $resolver);
    }

    /**
     * Overrides the name, logo address and accent colour. The resolver receives the site being viewed, or null on the
     * sign-in page and instance pages, and may also return `logo_dark` and `favicon` addresses. The site argument, the
     * dark logo and the favicon are available from {@see ModuleApi::CHART_MARKERS_SINCE}.
     *
     * @param  Closure(?Website): array<string, mixed>  $resolver
     */
    protected function brand(Closure $resolver): void
    {
        $this->app->make(ModuleExtensions::class)->brand($this->module->manifest->id, $resolver);
    }

    /**
     * Adds a status card to the instance health page, for administrators: a title, a status ("ok" or
     * "attention") and a few label/value lines. Return plain text only.
     *
     * @param  Closure(): array<string, mixed>  $resolver
     */
    protected function healthCard(Closure $resolver): void
    {
        $this->app->make(ModuleExtensions::class)->healthCard($this->module->manifest->id, $resolver);
    }

    /**
     * Draws dated notes on the traffic charts of a site, such as a launch or a campaign. The resolver receives the site
     * and the first and last local days of the period shown (Y-m-d) and returns a list of
     * `['date' => 'Y-m-d', 'label' => 'Short text', 'description' => 'Optional longer text']`. It runs on every report
     * of a site the module is active on: keep it to one query. Plain text only; at most 100 markers are drawn.
     *
     * Available from the Perysee release in {@see ModuleApi::CHART_MARKERS_SINCE}: `module.json` must require it in "core".
     *
     * @param  Closure(Website, string, string): array<int, array<string, string>>  $resolver
     */
    protected function chartMarkers(Closure $resolver): void
    {
        $this->app->make(ModuleExtensions::class)->chartMarkers($this->module->manifest->id, $resolver);
    }

    /**
     * Subscribes to a domain event (see the catalog in `App\Modules\Events`). The listener receives the event, runs only
     * while this module is enabled and, for an event about a site, only on the sites the module is active on. An exception
     * in it is counted against this module and never reaches the Core or another module. Delivery is best effort
     * (at most once, no ordering): do not rely on it for data that must not be lost.
     *
     * Available from the Perysee release in {@see ModuleApi::DOMAIN_EVENTS_SINCE}: `module.json` must require it in "core".
     * An event added later (a `SINCE` constant on its class) needs the release it names, for instance 0.5.0 for
     * `StorageBudgetExceeded`.
     *
     * @param  class-string<DomainEvent>  $event
     * @param  Closure(DomainEvent): mixed|class-string  $listener  A closure, or the name of a class with an __invoke method.
     */
    protected function listen(string $event, Closure|string $listener): void
    {
        $this->requireDomainEvents('listen');
        // An event added after the first release of the bus names its own release: an older Core would not have the class at all.
        $since = defined($event.'::SINCE') ? (string) constant($event.'::SINCE') : ModuleApi::DOMAIN_EVENTS_SINCE;
        if (version_compare($this->module->manifest->core, $since, '<')) {
            throw new InvalidManifest("Module {$this->module->manifest->id} listens to {$event}, which needs Perysee {$since} or later: set \"core\" to at least that version in module.json.");
        }
        $this->app->make(DomainEvents::class)->listen($this->module->manifest->id, $event, $listener);
    }

    /**
     * Declares a notification channel. $key is "{module id}.{name}". Other modules and the Core send through
     * `NotificationChannels::send($key, $target, $notification)`.
     *
     * @param  NotificationChannel|class-string<NotificationChannel>  $channel
     */
    protected function notificationChannel(string $key, NotificationChannel|string $channel): void
    {
        $this->requireDomainEvents('notificationChannel');
        $this->app->make(NotificationChannels::class)->register($this->module->manifest->id, $key, $channel);
    }

    /**
     * Declares a kind of message for the outgoing e-mail queue. $key is "{module id}.{name}"; the class rebuilds the
     * message from the JSON data given to `Outbox::queue($module, $to, $key, $payload)`.
     *
     * @param  class-string<QueuedMail>  $class
     */
    protected function mailType(string $key, string $class): void
    {
        if (version_compare($this->module->manifest->core, ModuleApi::MAIL_QUEUE_SINCE, '<')) {
            throw new InvalidManifest("Module {$this->module->manifest->id} calls mailType(), which needs Perysee ".ModuleApi::MAIL_QUEUE_SINCE.' or later: set "core" to at least that version in module.json.');
        }
        $this->app->make(MailTypes::class)->register($this->module->manifest->id, $key, $class);
    }

    /**
     * Declares a source of figures for periodic reports. $key is "{module id}.{name}".
     *
     * @param  ReportSource|class-string<ReportSource>  $source
     */
    protected function reportSource(string $key, ReportSource|string $source): void
    {
        $this->requireDomainEvents('reportSource');
        $this->app->make(ReportSources::class)->register($this->module->manifest->id, $key, $source);
    }

    /**
     * A module that uses these methods must say so in its manifest, so that an older Core refuses to enable it.
     */
    private function requireDomainEvents(string $method): void
    {
        if (version_compare($this->module->manifest->core, ModuleApi::DOMAIN_EVENTS_SINCE, '<')) {
            throw new InvalidManifest("Module {$this->module->manifest->id} calls {$method}(), which needs Perysee ".ModuleApi::DOMAIN_EVENTS_SINCE.' or later: set "core" to at least that version in module.json.');
        }
    }
}
