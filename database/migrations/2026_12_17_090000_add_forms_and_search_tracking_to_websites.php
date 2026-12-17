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

return new class extends Migration
{
    /**
     * Follow-up of the forms and of the internal search of a site (tracker 1.4.0): forms are a switch, the search is
     * the list of address parameters that carry the term, plus the selector of the element a page without result shows.
     * Additive and safe to run again.
     */
    public function up(): void
    {
        if (! Schema::hasTable('websites')) {
            return;
        }
        if (! Schema::hasColumn('websites', 'track_forms')) {
            Schema::table('websites', fn (Blueprint $table) => $table->boolean('track_forms')->default(false));
        }
        if (! Schema::hasColumn('websites', 'search_params')) {
            Schema::table('websites', fn (Blueprint $table) => $table->string('search_params', 160)->nullable());
        }
        if (! Schema::hasColumn('websites', 'search_empty')) {
            Schema::table('websites', fn (Blueprint $table) => $table->string('search_empty', 120)->nullable());
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('websites')) {
            return;
        }
        foreach (['track_forms', 'search_params', 'search_empty'] as $column) {
            if (Schema::hasColumn('websites', $column)) {
                Schema::table('websites', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
