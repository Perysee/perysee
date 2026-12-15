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

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tracking pixels (COL-13): an image address that records a load where no script runs (an e-mail, a page without
 * JavaScript, another platform). The token is public by design, printed in every e-mail and page that carries the
 * pixel, like the public key of a site: it is stored as is, so that the code can be copied again. Revoking it stops it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pixels')) {
            Schema::create('pixels', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->char('token', 32)->unique();
                $table->string('name', 120);
                // email, page (a page without JavaScript) or other (a platform that takes an image only).
                $table->string('purpose', 16);
                // An event (event_name) or a page view (path).
                $table->string('records', 16);
                $table->string('event_name', 64)->nullable();
                $table->string('path', 512)->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();
                $table->index(['website_id', 'revoked_at']);
            });
        }
        if (! Schema::hasTable('pixel_daily')) {
            // Loads per pixel, local day of the site and campaign (the c parameter, '' without one), and how many of
            // them came through a known mail image proxy. Written as they arrive; kept as long as the statistics.
            Schema::create('pixel_daily', function (Blueprint $table): void {
                // No foreign keys, like the other statistics: the rows leave with the site in batches (SiteTables).
                $table->unsignedBigInteger('website_id');
                $table->unsignedBigInteger('pixel_id');
                $table->date('stat_date');
                $table->string('campaign', 64)->default('');
                $table->unsignedInteger('loads')->default(0);
                $table->unsignedInteger('proxied')->default(0);
                $table->primary(['website_id', 'pixel_id', 'stat_date', 'campaign']);
                $table->index(['pixel_id', 'stat_date']);
                $table->index('stat_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pixel_daily');
        Schema::dropIfExists('pixels');
    }
};
