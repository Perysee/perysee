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
        if (! Schema::hasTable('js_error_states')) {
            Schema::create('js_error_states', function (Blueprint $table): void {
                $table->unsignedBigInteger('website_id');
                // Of the message and the file and line, as the report groups them.
                $table->char('error_hash', 64);
                $table->date('resolved_on');
                $table->unsignedBigInteger('resolved_count')->default(0);
                $table->primary(['website_id', 'error_hash'], 'js_error_states_pk');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('js_error_states');
    }
};
