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

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/** Ten requests a minute per address on the invitation links, whatever the token. */
class ThrottleInvitationLinks
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = 'invitation-ip:'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 10), 429, 'Too many attempts. Try again in a minute.');
        RateLimiter::hit($key, 60);

        return $next($request);
    }
}
