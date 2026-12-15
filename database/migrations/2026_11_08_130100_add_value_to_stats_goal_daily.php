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
    public function up(): void
    {
        // Thousandths of the site currency, summed like the hits they belong to; signed because a late event can move a hit.
        foreach (['value_sum', 'valued_hits'] as $column) {
            if (Schema::hasTable('stats_goal_daily') && ! Schema::hasColumn('stats_goal_daily', $column)) {
                Schema::table('stats_goal_daily', fn (Blueprint $table) => $table->bigInteger($column)->default(0));
            }
        }
    }

    public function down(): void
    {
        foreach (['valued_hits', 'value_sum'] as $column) {
            if (Schema::hasTable('stats_goal_daily') && Schema::hasColumn('stats_goal_daily', $column)) {
                Schema::table('stats_goal_daily', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
