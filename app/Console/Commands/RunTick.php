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

use App\Scheduling\Tick;
use App\Scheduling\TickReport;
use Illuminate\Console\Command;

class RunTick extends Command
{
    protected $signature = 'perysee:tick';

    protected $description = 'Run the due Core tasks in this process, as the scheduler does every minute (-v also lists the tasks not due)';

    public function handle(Tick $tick): int
    {
        $report = $tick->run();
        if ($report->locked) {
            $this->info('Another tick is running; nothing was done.');

            return self::SUCCESS;
        }
        foreach ($report->entries as $entry) {
            if ($entry['status'] === TickReport::NOT_DUE && ! $this->output->isVerbose()) {
                continue;
            }
            $time = in_array($entry['status'], [TickReport::RAN, TickReport::FAILED], true) ? sprintf(' (%.2f s)', $entry['seconds']) : '';
            $this->line(sprintf('%-9s %s%s', $entry['status'], $entry['task'], $time));
        }
        $count = fn (string $status): int => count($report->tasks($status));
        $this->line(sprintf('Tick: %d ran, %d failed, %d deferred in %.2f s%s.', $count(TickReport::RAN), $count(TickReport::FAILED), $count(TickReport::DEFERRED), $report->seconds, $report->stopped ? '; stopped after the update' : ''));

        return self::SUCCESS;
    }
}
