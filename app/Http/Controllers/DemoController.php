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

namespace App\Http\Controllers;

use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DemoController extends Controller
{
    public function show(Request $request, Website $website): View
    {
        abort_unless(app()->environment('local') && $website->is_demo, 404);
        Gate::authorize('view', $website);
        $page = in_array($request->query('page'), ['about', 'pricing'], true) ? $request->query('page') : 'home';

        return view('demo', compact('website', 'page'));
    }
}
