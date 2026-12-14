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
        if (! Schema::hasTable('api_tokens')) {
            Schema::create('api_tokens', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->char('token_hash', 64)->unique();
                $table->string('token_hint', 6);
                $table->string('label', 120)->default('');
                $table->json('scopes');
                $table->unsignedSmallInteger('rate_per_minute')->default(60);
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->unsignedInteger('use_count')->default(0);
                $table->timestamps();
                $table->index(['website_id', 'revoked_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
    }
};
