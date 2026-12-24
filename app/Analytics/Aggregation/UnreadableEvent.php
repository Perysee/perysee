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

namespace App\Analytics\Aggregation;

use RuntimeException;
use Throwable;

/** One event of a batch cannot be counted. */
class UnreadableEvent extends RuntimeException
{
    public function __construct(public readonly int $eventId, Throwable $previous)
    {
        parent::__construct('An event cannot be consolidated.', previous: $previous);
    }
}
