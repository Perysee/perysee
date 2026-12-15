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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Site roles become a string checked by App\Support\SiteRole (owner, analyst, viewer, client) instead of an enum
 * (ADR 017). Existing values are kept as they are. MariaDB rebuilds both tables for this change; they stay small.
 */
return new class extends Migration
{
    private const TABLES = ['site_members', 'site_invitations'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'role')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string('role', 20)->change());
            }
        }
    }

    public function down(): void
    {
        // Back to the enum only when no row holds a newer role: MariaDB would otherwise turn them into ''.
        foreach (self::TABLES as $table) {
            if (DB::table($table)->whereNotIn('role', ['owner', 'viewer'])->exists()) {
                throw new RuntimeException("{$table} holds analyst or client roles: change them before rolling back.");
            }
        }
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->enum('role', ['owner', 'viewer'])->change());
        }
    }
};
