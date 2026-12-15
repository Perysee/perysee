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

use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\PixelImageController;
use App\Http\Controllers\TrackingController;
use Illuminate\Support\Facades\Route;

Route::get('/lueur.js', [TrackingController::class, 'script'])->name('tracker.script');
Route::post('/api/collect', [TrackingController::class, 'collect'])->name('tracker.collect');
Route::options('/api/collect', [TrackingController::class, 'preflight'])->name('tracker.preflight');
// Tracking pixels (COL-13): an image where no script runs. Outside the web group, like the collector: no cookie.
Route::get('/p/{token}.gif', PixelImageController::class)->name('tracker.pixel');
// Read by the WordPress and PrestaShop plugins (server to server) with the public site key.
Route::get('/api/sites/{publicId}/integration', [IntegrationController::class, 'show'])->name('tracker.integration');
