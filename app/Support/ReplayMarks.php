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
 * Where the collector remembers the sends (the `b` identifier of a batch) whose events it stored, so that a replay is
 * not stored twice. A {@see Coordination} that also implements this interface keeps them with its counters; the
 * others leave them to the application cache ({@see CacheCoordination}). Losing a mark only means that a later
 * replay of that send is stored again.
 */
interface ReplayMarks
{
    public function stored(int $siteId, string $send): bool;

    /** @param  list<string>  $sends */
    public function markStored(int $siteId, array $sends, int $seconds): void;
}
