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

use App\Analytics\Ingestion\SiteCache;
use Database\Factories\WebsiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'domain', 'allowed_domains', 'timezone', 'tracking_mode', 'consent_required', 'excluded_paths', 'blocked_referrers', 'currency', 'track_outbound', 'track_downloads', 'track_404', 'track_forms', 'track_errors', 'track_vitals', 'track_reading', 'track_visitors', 'search_params', 'search_empty'])]
class Website extends Model
{
    /** @use HasFactory<WebsiteFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Website $website): void {
            $website->public_id ??= (string) Str::uuid();
        });
        // The collector keeps the site row between hits (SiteCache).
        static::saved(fn () => SiteCache::flush());
        static::deleted(fn () => SiteCache::flush());
    }

    protected $hidden = ['crawl_key_hash'];

    protected function casts(): array
    {
        return ['allowed_domains' => 'array', 'consent_required' => 'boolean', 'is_demo' => 'boolean', 'excluded_paths' => 'array', 'blocked_referrers' => 'array', 'first_collected_at' => 'datetime', 'deleting_at' => 'datetime', 'track_outbound' => 'boolean', 'track_downloads' => 'boolean', 'track_404' => 'boolean', 'track_forms' => 'boolean', 'track_errors' => 'boolean', 'track_vitals' => 'boolean', 'track_reading' => 'boolean', 'track_visitors' => 'boolean'];
    }

    public function shareLinks(): HasMany
    {
        return $this->hasMany(ShareLink::class);
    }

    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(SiteInvitation::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'site_members')->withPivot('role')->withTimestamps();
    }

    /** @var array<int, ?string> Roles read during this request, by user id: the policies ask several times per page. */
    private array $roles = [];

    /** The role of this user on the site ('owner', 'viewer', …), or null when not a member. One read per user and instance. */
    public function roleOf(User $user): ?string
    {
        if (! array_key_exists($user->id, $this->roles)) {
            // A site listed through the user's own sites already carries the role in its pivot: no read needed.
            $pivot = $this->relationLoaded('pivot') ? $this->getRelation('pivot') : null;
            $this->roles[$user->id] = $pivot !== null && (int) $pivot->getAttribute('user_id') === $user->id && $pivot->getAttribute('role') !== null
                ? $pivot->getAttribute('role')
                : $this->members()->whereKey($user->id)->first()?->pivot->role;
        }

        return $this->roles[$user->id];
    }

    /** Forgets the roles read, after the members of the site changed. */
    public function forgetRoles(): void
    {
        $this->roles = [];
    }
}
