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
        if (Schema::hasTable('measured_sessions') && ! Schema::hasColumn('measured_sessions', 'entry_source')) {
            Schema::table('measured_sessions', fn (Blueprint $table) => $table->string('entry_source', 512)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('measured_sessions', 'entry_source')) {
            Schema::table('measured_sessions', fn (Blueprint $table) => $table->dropColumn('entry_source'));
        }
    }
};
