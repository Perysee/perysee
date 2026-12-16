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

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tracking pixel of a site (COL-13). Its token is public: it is in every e-mail or page that carries the pixel.
 */
class Pixel extends Model
{
    public const PURPOSES = ['email', 'page', 'other'];

    public const RECORDS = ['event', 'pageview'];

    /** Characters of the token: 32 of the URL-safe base64 alphabet, about 190 bits. */
    public const TOKEN_PATTERN = '/^[A-Za-z0-9_-]{32}$/D';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['revoked_at' => 'datetime'];
    }

    public static function newToken(): string
    {
        return substr(rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '='), 0, 32);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
