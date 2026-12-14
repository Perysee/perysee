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

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    public function websites(): BelongsToMany
    {
        return $this->belongsToMany(Website::class, 'site_members')->withPivot('role')->withTimestamps();
    }

    /** Read once per request: the model is loaded again by the next one, so a change of role is seen at once. */
    private ?bool $portalOnly = null;

    /**
     * Whether this person only uses the client portal: no instance administrator, at least one site, and the client
     * role on every one of them (ADR 017). Never stored in the session.
     */
    public function isPortalOnly(): bool
    {
        if ($this->is_admin) {
            return false;
        }
        if ($this->portalOnly === null) {
            $roles = DB::table('site_members')->where('user_id', $this->id)
                ->selectRaw('count(*) as sites, sum(case when role = ? then 1 else 0 end) as clients', ['client'])->first();
            $this->portalOnly = (int) $roles->sites > 0 && (int) $roles->sites === (int) $roles->clients;
        }

        return $this->portalOnly;
    }

    public function twoFactor(): HasOne
    {
        return $this->hasOne(UserTwoFactor::class);
    }

    public function userSessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }

    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
