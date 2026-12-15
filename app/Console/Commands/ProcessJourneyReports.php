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

namespace App\Console\Commands;

use App\Analytics\Reporting\JourneyReports;
use Illuminate\Console\Command;

class ProcessJourneyReports extends Command
{
    protected $signature = 'perysee:journey-reports {--batch=500} {--budget=10}';

    protected $description = 'Process resumable funnel and journey reports within a time budget';

    public function handle(JourneyReports $reports): int
    {
        $batch = filter_var($this->option('batch'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        $budget = filter_var($this->option('budget'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 30]]);
        if ($batch === false || $budget === false) {
            $this->error('Use batch 1–1000 and budget 1–30 seconds.');

            return self::FAILURE;
        }
        $deadline = microtime(true) + $budget;
        while (microtime(true) < $deadline && $reports->tick($batch)) {
        }

        return self::SUCCESS;
    }
}
