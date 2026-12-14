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

use App\Http\Controllers\PublicShareController;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\ResolveShareLink;
use Illuminate\Support\Facades\Route;

// Public, read-only report links. No account is involved: the link itself is the credential.
Route::middleware(['web', EnsureInstalled::class, ResolveShareLink::class])->name('share.')->group(function (): void {
    Route::get('/s/{token}', [PublicShareController::class, 'show'])->name('show');
    Route::post('/s/{token}/unlock', [PublicShareController::class, 'unlock'])->name('unlock');
    Route::get('/s/{token}/api/{report}', [PublicShareController::class, 'api'])->whereIn('report', ['overview', 'timeseries', 'dimensions'])->name('api');
});
