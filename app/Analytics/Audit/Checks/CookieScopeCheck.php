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
 * A static statement about the tracker, checked by TrackerConstantsTest against the text of lueur.js: the cookie is
 * named after the site and has no Domain attribute, so the browser sends it to the exact host that set it and no
 * identifier is shared between sites, domains or subdomains. Since tracker 1.2.0 (ADR 015) the events that wait after a
 * refusal of the collector are kept in sessionStorage under the same per-site name: that storage belongs to one origin
 * and one tab and disappears with it, and the events are kept without their session identifier. Only the profiles
 * that ask for it list this check.
 */
final class CookieScopeCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'measurement.cookie_scope';
    }

    public function run(AuditContext $context): Finding
    {
        return $this->finding(
            Finding::OK,
            __('Cookie specific to the site'),
            __('one cookie per site, with no Domain attribute'),
            __('The name of the cookie carries the identifier of the site and it is set for the host of the page only, so no identifier is shared between sites, domains or subdomains. Events waiting after a refusal of the collector stay in the session storage of the tab, which belongs to the page origin alone and is erased when the tab closes; they are kept without the session identifier.'),
            __('no identifier shared between domains'),
        );
    }
}
