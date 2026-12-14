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

namespace App\Modules\Api;

use App\Models\Website;
use App\Modules\ModuleApi;
use Illuminate\Http\Request;
use LogicException;

/**
 * What a route a module serves under /api/v1/modules/{id} may know of its request. The bearer token has already been
 * checked: it is valid, carries the scope "module:{id}", and its site has the module active. The token covers one
 * site and only that one; nothing else is reachable from it.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::MODULE_API_SINCE}.
 */
final class ModuleApiRoutes
{
    /** The scope a token needs to call the API routes of a module. */
    public static function scope(string $module): string
    {
        return 'module:'.$module;
    }

    /** The site of the token, the only site the request may read. */
    public static function site(Request $request): Website
    {
        $site = $request->attributes->get('api_site');
        if (! $site instanceof Website) {
            throw new LogicException('This request did not come through a module API route.');
        }

        return $site;
    }
}
