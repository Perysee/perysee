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
 * A rate limit that counts a group of attempts at once (a batch of events counts one per event). Kept apart from
 * {@see Coordination}, whose three-parameter throttle() modules implement: a Coordination that also implements this
 * interface is asked once per batch; one that does not is asked once per event.
 */
interface BatchThrottle
{
    /**
     * Counts `$hits` attempts and tells whether they are allowed. They are allowed or refused together: a refused
     * group is not counted, and a group larger than `$maxAttempts` is always refused.
     */
    public function throttleMany(string $key, int $maxAttempts, int $decaySeconds, int $hits): bool;
}
