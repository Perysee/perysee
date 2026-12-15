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
     * How a path goal compares its value with the page path: exact (every version written before this column),
     * prefix or wildcard (App\Goals\PathMatcher). Additive and safe to run again.
     */
    public function up(): void
    {
        if (Schema::hasTable('goal_versions') && ! Schema::hasColumn('goal_versions', 'match_mode')) {
            Schema::table('goal_versions', fn (Blueprint $table) => $table->string('match_mode', 10)->default('exact'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('goal_versions') && Schema::hasColumn('goal_versions', 'match_mode')) {
            Schema::table('goal_versions', fn (Blueprint $table) => $table->dropColumn('match_mode'));
        }
    }
};
