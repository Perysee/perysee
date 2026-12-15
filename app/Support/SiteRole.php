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

declare(strict_types=1);

namespace App\Support;

/**
 * The role of a member on a site, and the only table of what each role may do (ADR 017). WebsitePolicy reads it; no
 * code compares a role with a literal any more. An instance administrator gets the rights of their role on the site
 * and nothing more: being an administrator is about the instance pages, not about the sites.
 *
 * Capabilities, which are also the abilities of the site policy that modules may ask for (module API, 0.16.0):
 * - view: the statistics of the site, their exports, goals and funnels as reports, annotations on the charts;
 * - seeSetup: the tracking snippet and its check, the team, the continuity log, the configuration pages of modules;
 * - manageMeasurement: goals, funnels, annotations, scheduled reports and alerts;
 * - share: public share links;
 * - update: the settings of the site and of its tracking;
 * - delete, manageMembers, manageApiTokens.
 */
enum SiteRole: string
{
    case Owner = 'owner';
    case Analyst = 'analyst';
    case Viewer = 'viewer';
    case Client = 'client';

    private const CAPABILITIES = [
        'owner' => ['view', 'seeSetup', 'manageMeasurement', 'share', 'update', 'delete', 'manageMembers', 'manageApiTokens'],
        'analyst' => ['view', 'seeSetup', 'manageMeasurement', 'share'],
        'viewer' => ['view', 'seeSetup'],
        'client' => ['view'],
    ];

    /** Every capability a role can hold, in the order the interface lists them. */
    public const ALL = ['view', 'seeSetup', 'manageMeasurement', 'share', 'update', 'delete', 'manageMembers', 'manageApiTokens'];

    /** @return list<string> the roles, highest first */
    public static function values(): array
    {
        return array_map(fn (self $role): string => $role->value, self::cases());
    }

    public static function of(?string $value): ?self
    {
        return $value === null ? null : self::tryFrom($value);
    }

    public function can(string $capability): bool
    {
        return in_array($capability, self::CAPABILITIES[$this->value], true);
    }

    /** @return array<string, bool> every capability with whether this role holds it */
    public function capabilities(): array
    {
        return array_combine(self::ALL, array_map(fn (string $capability): bool => $this->can($capability), self::ALL));
    }

    public function rank(): int
    {
        return match ($this) {
            self::Owner => 4,
            self::Analyst => 3,
            self::Viewer => 2,
            self::Client => 1,
        };
    }

    public function outranks(self $other): bool
    {
        return $this->rank() > $other->rank();
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Analyst => __('Analyst'),
            self::Viewer => __('Viewer'),
            self::Client => __('Client'),
        };
    }

    /** One sentence for the team page: what this role can do. */
    public function description(): string
    {
        return match ($this) {
            self::Owner => __('Everything: settings, tracking, members and deleting the site.'),
            self::Analyst => __('Goals, funnels, annotations, share links, reports and alerts. No settings, members or deletion.'),
            self::Viewer => __('Reads the statistics and the tracking setup. Changes nothing.'),
            self::Client => __('Reads the statistics only, in a lighter interface without setup, members or tokens.'),
        };
    }
}
