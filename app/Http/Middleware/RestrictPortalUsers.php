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

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The client portal (ADR 017): a person who is only a client of their sites reaches their sites, their account and
 * nothing else. The list is of what is allowed, so a new page stays closed to clients until it is added here. The
 * pages of a site are still checked by the site policy, which refuses the setup to a client.
 */
class RestrictPortalUsers
{
    /** Route names a portal user may open; a trailing * matches a prefix. */
    private const ALLOWED = [
        'home', 'logout', 'password.*', 'account.*', 'invitations.*', 'login*', 'install*', 'share.*', 'modules.assets',
        'sites.index', 'sites.show', 'sites.overview', 'sites.section', 'sites.emails', 'sites.email-links', 'sites.api', 'sites.api.recent', 'sites.filter-options',
        'sites.favicon', 'sites.export', 'sites.goals.index', 'sites.goals.show', 'sites.goals.api', 'sites.goals.export',
        'sites.funnels.index', 'sites.funnels.show', 'sites.funnels.calculate', 'sites.journeys', 'sites.journeys.calculate',
        'sites.journeys.status', 'sites.journeys.export', 'sites.events.properties.*', 'sites.broken-links', 'sites.broken-links.export', 'sites.errors', 'sites.errors.export', 'sites.performance', 'sites.performance.export', 'sites.reading', 'sites.reading.export', 'sites.crawlers', 'sites.crawlers.export', 'sites.team.leave',
        // Public pages of modules, such as the unsubscribe link of a report.
        '*.public.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || ! $user->isPortalOnly()) {
            return $next($request);
        }
        $name = (string) $request->route()?->getName();
        if ($name === 'dashboard') {
            return redirect()->route('sites.index');
        }
        foreach (self::ALLOWED as $pattern) {
            if (fnmatch($pattern, $name)) {
                return $next($request);
            }
        }
        abort(403);
    }
}
