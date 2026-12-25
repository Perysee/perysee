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

use App\Http\Controllers\ConnectController;
use App\Http\Controllers\CrawlCollectController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\PixelImageController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\VitalCollectController;
use Illuminate\Support\Facades\Route;

Route::get('/lueur.js', [TrackingController::class, 'script'])->name('tracker.script');
Route::post('/api/collect', [TrackingController::class, 'collect'])->name('tracker.collect');
Route::options('/api/collect', [TrackingController::class, 'preflight'])->name('tracker.preflight');
// Web Vitals: added to daily counters, never stored as events.
Route::post('/api/vitals', VitalCollectController::class)->name('tracker.vitals');
// Visits of AI robots, sent by the server of the site with its write key.
Route::post('/api/crawls', CrawlCollectController::class)->name('tracker.crawls');
// Tracking pixels (COL-13): an image where no script runs. Outside the web group, like the collector: no cookie.
Route::get('/p/{token}.gif', PixelImageController::class)->name('tracker.pixel');
// Read by the WordPress and PrestaShop plugins (server to server) with the public site key.
// The one-click connection of the WordPress plugin, from its server (no session): a single-use code and its verifier.
Route::post('/api/connect/exchange', [ConnectController::class, 'exchange'])->middleware('throttle:plugin-connect')->name('connect.exchange');
Route::get('/api/sites/{publicId}/integration', [IntegrationController::class, 'show'])->name('tracker.integration');
