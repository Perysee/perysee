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
 * A {@see ReplayMarks} that can take the mark of a send in one atomic step, before its events are stored: of two
 * requests carrying the same send at the same moment, only one obtains it. The mark is given back when the send was
 * not stored.
 */
interface ReplayClaims extends ReplayMarks
{
    /** Marks the send and tells whether this call did it; false when it was already marked. */
    public function claim(int $siteId, string $send, int $seconds): bool;

    /** @param  list<string>  $sends */
    public function release(int $siteId, array $sends): void;
}
