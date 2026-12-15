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

use App\Scheduling\Tick;
use Illuminate\Support\Facades\Schedule;

// The Core tasks run one after the other inside this process (ADR 013): see App\Scheduling\CoreTasks for the list and
// their times. Overlapping ticks are excluded by the tick's own cache lock, not by withoutOverlapping(). Modules still
// register their tasks in this schedule (ModuleProvider::schedule()).
Schedule::call(fn () => app(Tick::class)->run())->everyMinute()->name('perysee:tick');
