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

namespace App\Analytics\Audit\Checks;

use App\Analytics\Audit\AuditContext;
use App\Analytics\Audit\Finding;

/**
 * Automatic tracking (outbound links, downloads, pages not found) of each site. Informative: these options add custom
 * events, and only take effect once the site's pages carry the tracking snippet as it is shown after the change.
 */
final class AutoTrackingCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'sites.auto_tracking';
    }

    public function run(AuditContext $context): Finding
    {
        $on = ['track_outbound' => [], 'track_downloads' => [], 'track_404' => []];
        foreach ($context->sites()['sites'] as $site) {
            foreach (array_keys($on) as $option) {
                if ($site[$option]) {
                    $on[$option][] = $site['name'];
                }
            }
        }
        $count = fn (string $option): string => $on[$option] === [] ? __('no site') : $this->sites(count($on[$option]));
        $names = array_values(array_unique(array_merge(...array_values($on))));

        return $this->finding(
            Finding::OK,
            __('Automatic tracking'),
            __('outbound links on :outbound, downloads on :downloads, not-found pages on :missing', ['outbound' => $count('track_outbound'), 'downloads' => $count('track_downloads'), 'missing' => $count('track_404')]),
            $names === []
                ? __('No site tracks outbound links, downloads or pages not found automatically.')
                : __('These sites send automatic events once their pages carry the snippet shown in their tracking settings: :sites.', ['sites' => $this->names($names)]),
            null,
            route('sites.index', [], false),
        );
    }
}
