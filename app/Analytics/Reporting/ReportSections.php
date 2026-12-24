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

namespace App\Analytics\Reporting;

/**
 * The single map from a named section of the reports to the dimension reports it allows. Public share links use
 * SECTIONS; the read API adds the two scopes that have no dimension (goals and funnels).
 */
final class ReportSections
{
    /** Sections a share link can expose, and the dimension reports each one allows. */
    public const SECTIONS = [
        'overview' => [],
        'pages' => ['path', 'entry_path', 'exit_path'],
        'sources' => ['source'],
        'campaigns' => ['campaign'],
        'devices' => ['device', 'device_brand', 'browser'],
        'countries' => ['country'],
        'events' => ['event'],
    ];

    /** Scopes an API token can carry: every section plus goals, funnels and tracking pixels. */
    public const SCOPES = self::SECTIONS + ['goals' => [], 'funnels' => [], 'pixels' => []];

    /** What the WordPress plugin reads, and nothing more: offered as a preset of a new token, given by its connection. */
    public const WORDPRESS = ['overview', 'pages', 'sources', 'devices', 'countries', 'events'];

    /** The section that serves a dimension report, or null when none does. */
    public static function sectionOf(string $dimension): ?string
    {
        foreach (self::SECTIONS as $section => $dimensions) {
            if (in_array($dimension, $dimensions, true)) {
                return $section;
            }
        }

        return null;
    }

    /**
     * Dimension reports the given sections allow.
     *
     * @param  list<string>  $sections
     * @return list<string>
     */
    public static function dimensions(array $sections): array
    {
        return array_values(array_unique(array_merge([], ...array_map(fn (string $section): array => self::SECTIONS[$section] ?? [], $sections))));
    }
}
