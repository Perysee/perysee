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

namespace App\Support;

use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Changes to who can access a site. Each one runs under a lock on the site row, so two owners demoting or removing
 * each other at the same moment cannot leave the site without an owner. The right of the actor is checked again under
 * that lock: an owner demoted while their request waited for it can no longer change the team.
 */
class SiteTeam
{
    public function changeRole(Website $website, User $actor, User $member, string $role): void
    {
        $this->locked($website, $actor, $member, function () use ($website, $member, $role): void {
            if ($role !== 'owner') {
                $this->ensureAnotherOwner($website, $member);
            }
            $website->members()->updateExistingPivot($member->id, ['role' => $role]);
            $website->forgetRoles();
            if (! SiteRole::from($role)->can('manageMembers')) {
                $this->revokeInvitationsOf($website, $member);
            }
        });
    }

    public function remove(Website $website, User $actor, User $member): void
    {
        $this->locked($website, $actor, $member, fn () => $this->detach($website, $member));
    }

    /** A member leaving the site: only the rule of the last owner applies. */
    public function leave(Website $website, User $member): void
    {
        $this->locked($website, null, $member, fn () => $this->detach($website, $member));
    }

    private function detach(Website $website, User $member): void
    {
        $this->ensureAnotherOwner($website, $member);
        $website->members()->detach($member->id);
        $website->forgetRoles();
        $this->revokeInvitationsOf($website, $member);
    }

    /** The invitations a member sent do not outlive their right to invite. */
    private function revokeInvitationsOf(Website $website, User $member): void
    {
        $website->invitations()->pending()->where('invited_by', $member->id)->update(['revoked_at' => now('UTC')]);
    }

    private function locked(Website $website, ?User $actor, User $member, \Closure $change): void
    {
        DB::transaction(function () use ($website, $actor, $member, $change): void {
            $locked = Website::whereKey($website->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->deleting_at, 409);
            if ($actor !== null) {
                // A fresh model: the roles read before the lock may be stale.
                Gate::forUser($actor)->authorize('manageMembers', $locked);
            }
            abort_if(! $locked->members()->whereKey($member->id)->exists(), 404);
            $change();
        });
    }

    /** Refuses when the member is an owner and the only one. */
    private function ensureAnotherOwner(Website $website, User $member): void
    {
        $owners = $website->members()->wherePivot('role', 'owner');
        if ((clone $owners)->whereKey($member->id)->exists() && (clone $owners)->count() < 2) {
            throw ValidationException::withMessages(['member' => __('A site needs at least one owner.')]);
        }
    }
}
