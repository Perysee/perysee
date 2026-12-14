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
        if (Schema::hasTable('websites') && ! Schema::hasColumn('websites', 'currency')) {
            Schema::table('websites', fn (Blueprint $table) => $table->char('currency', 3)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('websites') && Schema::hasColumn('websites', 'currency')) {
            Schema::table('websites', fn (Blueprint $table) => $table->dropColumn('currency'));
        }
    }
};
