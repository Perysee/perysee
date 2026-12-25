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

namespace App\Analytics\Ingestion;

use App\Models\Website;

/**
 * The referrers a site refuses: a host and its subdomains. Only the view that carries one is left out, since the
 * following views of a visit no longer name it.
 */
final class BlockedReferrers
{
    public static function matches(Website $site, ?string $referrer): bool
    {
        $host = strtolower((string) parse_url((string) $referrer, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        foreach ($site->blocked_referrers ?? [] as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.'.$blocked)) {
                return true;
            }
        }

        return false;
    }
}
