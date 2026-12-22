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

namespace App\Http\Concerns;

use Illuminate\Http\Request;

trait AppliesHomeDefaults
{
    /** A home screen opens on thirty days compared with the previous ones; `compare=off` turns the comparison off. */
    private function applyHomeDefaults(Request $request): void
    {
        if (! $request->hasAny(['period', 'from', 'to'])) {
            $request->query->set('period', '30d');
        }
        if (! $request->has('compare')) {
            $request->query->set('compare', 'previous');
        } elseif ($request->query('compare') === 'off') {
            $request->query->remove('compare');
        }
    }

    /** Behaviour reports (goals, funnels, journeys) open on thirty days too, without any comparison. */
    private function applyPeriodDefault(Request $request): void
    {
        if (! $request->hasAny(['period', 'from', 'to'])) {
            $request->query->set('period', '30d');
        }
    }
}
