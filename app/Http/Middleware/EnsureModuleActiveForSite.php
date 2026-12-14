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

namespace App\Http\Middleware;

use App\Models\Website;
use App\Modules\ModuleScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applied to every route a module registers: when the route concerns a site, the module must be active for it.
 */
class EnsureModuleActiveForSite
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $site = $request->route('website');
        if ($site !== null && ! $site instanceof Website) {
            $site = Website::find($site);
        }
        abort_unless($site === null || app(ModuleScope::class)->isActiveFor($module, $site), 404);

        return $next($request);
    }
}
