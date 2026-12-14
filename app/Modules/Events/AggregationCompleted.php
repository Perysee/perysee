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

namespace App\Modules\Events;

use App\Modules\Contracts\DomainEvent;

/**
 * An aggregation pass consolidated at least one collected event. Published after the pass, never during collection.
 *
 * @api
 */
final readonly class AggregationCompleted implements DomainEvent
{
    public const NAME = 'aggregation.completed';

    public const SCHEMA = 1;

    public function __construct(
        public int $processed,
        public int $durationMs,
        public string $at,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function schema(): int
    {
        return self::SCHEMA;
    }

    public function siteId(): ?int
    {
        return null;
    }

    public function payload(): array
    {
        return ['processed' => $this->processed, 'duration_ms' => $this->durationMs, 'at' => $this->at];
    }
}
