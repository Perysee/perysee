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
 * The consent of the recipients of an e-mail pixel (COL-13). A pixel cannot ask for it, so the sender collects it when
 * people subscribe, and attests it here: who, when, and where the recipients agreed. Without it (`none`), the loads
 * of the pixel are refused on a site that requires consent, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('pixels', 'consent_basis')) {
            return;
        }
        Schema::table('pixels', function (Blueprint $table): void {
            // none or recipient (the recipients agreed when they subscribed, as attested by the sender).
            $table->string('consent_basis', 16)->default('none')->after('path');
            $table->foreignId('consent_attested_by')->nullable()->after('consent_basis')->constrained('users')->nullOnDelete();
            $table->timestamp('consent_attested_at')->nullable()->after('consent_attested_by');
            // Where they agreed, in the words of the sender, e.g. "Brevo signup form".
            $table->string('consent_source', 160)->nullable()->after('consent_attested_at');
        });
    }

    public function down(): void
    {
        Schema::table('pixels', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('consent_attested_by');
            $table->dropColumn(['consent_basis', 'consent_attested_at', 'consent_source']);
        });
    }
};
