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

use App\Licensing\LicenseException;
use App\Licensing\Licensing;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/**
 * The license of the instance, managed by administrators: activation with a key created in a Perysee account,
 * manual refresh and deactivation. Nothing is sent to Perysee before an activation.
 */
class LicenseController extends Controller
{
    public function show(Request $request, Licensing $licensing): Response
    {
        abort_unless($request->user()->is_admin, 403);

        return Ui::render('settings.license', ['license' => $licensing->status() + ['local_sites' => $licensing->trackedSites()]]);
    }

    public function activate(Request $request, Licensing $licensing): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $key = $request->validate(['key' => ['required', 'string', 'max:200']])['key'];
        try {
            $licensing->activate($key);
        } catch (LicenseException $exception) {
            throw ValidationException::withMessages(['key' => $exception->getMessage()]);
        }

        return redirect()->route('settings.license')->with('status', 'License activated.');
    }

    public function refresh(Request $request, Licensing $licensing): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $status = $licensing->refresh();

        return redirect()->route('settings.license')->with('status', $status['error'] === null ? 'License checked.' : 'The license could not be checked.');
    }

    public function deactivate(Request $request, Licensing $licensing): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        try {
            $licensing->deactivate();
        } catch (LicenseException $exception) {
            return redirect()->route('settings.license')->with('error', $exception->getMessage());
        }

        return redirect()->route('settings.license')->with('status', 'License deactivated. The sites of this instance no longer count toward your plan.');
    }
}
