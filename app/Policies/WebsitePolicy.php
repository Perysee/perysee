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

namespace App\Policies;

use App\Models\User;
use App\Models\Website;
use App\Support\SiteRole;

/**
 * What a member may do on a site, read from the table of SiteRole (ADR 017). An instance administrator has no implicit
 * right on a site: only their role there counts. The ability names are part of the module API (0.16.0 for seeSetup,
 * manageMeasurement and delete).
 */
class WebsitePolicy
{
    public function view(User $user, Website $website): bool
    {
        return $this->allows($user, $website, 'view');
    }

    /** The tracking snippet and its check, the team, the continuity log and the configuration pages of modules. */
    public function seeSetup(User $user, Website $website): bool
    {
        return $this->allows($user, $website, 'seeSetup');
    }

    /** Goals, funnels, annotations, scheduled reports and alerts. */
    public function manageMeasurement(User $user, Website $website): bool
    {
        return $this->allows($user, $website, 'manageMeasurement');
    }

    /** The settings of the site and of its tracking. */
    public function update(User $user, Website $website): bool
    {
        return $this->allows($user, $website, 'update');
    }

    public function delete(User $user, Website $website): bool
    {
        return $this->allows($user, $website, 'delete');
    }

    public function share(User $user, Website $website): bool
    {
        return $this->allows($user, $website, 'share');
    }

    public function manageApiTokens(User $user, Website $website): bool
    {
        return $this->allows($user, $website, 'manageApiTokens');
    }

    /** Inviting, changing roles and removing members. */
    public function manageMembers(User $user, Website $website): bool
    {
        return $this->allows($user, $website, 'manageMembers');
    }

    public function leave(User $user, Website $website): bool
    {
        return $this->view($user, $website);
    }

    private function allows(User $user, Website $website, string $capability): bool
    {
        return SiteRole::of($website->roleOf($user))?->can($capability) ?? false;
    }
}
