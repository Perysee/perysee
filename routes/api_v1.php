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

use App\Http\Controllers\Api\V1\FunnelController;
use App\Http\Controllers\Api\V1\GoalController;
use App\Http\Controllers\Api\V1\OpenApiController;
use App\Http\Controllers\Api\V1\PixelController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SiteController;
use App\Http\Middleware\ResolveApiToken;
use Illuminate\Support\Facades\Route;

// read-api: the read-only API. No session, no cookie, no CSRF: the bearer token is the credential, and it carries the site.
Route::prefix('api/v1')->name('api.v1.')->group(function (): void {
    Route::middleware(ResolveApiToken::class)->group(function (): void {
        Route::get('/site', SiteController::class)->name('site');
        Route::get('/overview', [ReportController::class, 'overview'])->name('overview');
        Route::get('/timeseries', [ReportController::class, 'timeseries'])->name('timeseries');
        Route::get('/dimensions/{dimension}', [ReportController::class, 'dimension'])->name('dimension');
        Route::get('/events/{name}/properties', [ReportController::class, 'eventProperties'])->where('name', '[A-Za-z][A-Za-z0-9_.:-]{0,63}')->name('events.properties');
        Route::get('/broken-links', [ReportController::class, 'brokenLinks'])->name('broken-links');
        Route::get('/errors', [ReportController::class, 'errors'])->name('errors');
        Route::get('/performance', [ReportController::class, 'performance'])->name('performance');
        Route::get('/reading', [ReportController::class, 'reading'])->name('reading');
        Route::get('/crawlers', [ReportController::class, 'crawlers'])->name('crawlers');
        Route::get('/goals', [GoalController::class, 'index'])->name('goals');
        Route::get('/goals/{id}', [GoalController::class, 'show'])->name('goals.show');
        Route::get('/funnels', [FunnelController::class, 'index'])->name('funnels');
        Route::get('/funnels/{id}', [FunnelController::class, 'show'])->name('funnels.show');
        Route::get('/pixels', [PixelController::class, 'index'])->name('pixels');
        Route::get('/pixels/{id}', [PixelController::class, 'show'])->name('pixels.show');
    });
    // The description of the API needs no token.
    Route::get('/openapi.json', OpenApiController::class)->name('openapi');
});
