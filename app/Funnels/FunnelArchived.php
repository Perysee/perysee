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

namespace App\Funnels;

use App\Modules\ModuleApi;
use RuntimeException;

/**
 * An archived funnel keeps its history but no longer takes new versions.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final class FunnelArchived extends RuntimeException
{
    public function __construct(public readonly int $funnelId)
    {
        parent::__construct('Funnel '.$funnelId.' is archived.');
    }
}
