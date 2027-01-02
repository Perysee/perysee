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

/** Why the collector refused a request, or what an installation test proved. The values are stored. */
enum RejectionCause: string
{
    case UnknownSite = 'unknown_site';
    case DomainNotAllowed = 'domain_not_allowed';
    case ConsentMissing = 'consent_missing';
    case Quota = 'quota';
    case InvalidPayload = 'invalid_payload';
    case ModeMismatch = 'mode_mismatch';
    case PathExcluded = 'path_excluded';
    case ReferrerBlocked = 'referrer_blocked';
    case Bot = 'bot';
    /** Not a rejection: a signed installation test reached the collector. */
    case ProbeOk = 'probe_ok';

    /** @return list<self> */
    public static function rejections(): array
    {
        return array_values(array_filter(self::cases(), fn (self $cause): bool => $cause !== self::ProbeOk));
    }
}
