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

use App\Analytics\Aggregation\Segments;
use Illuminate\Console\Command;

class RebuildSegments extends Command
{
    protected $signature = 'perysee:rebuild-segments {--batch=500}';

    protected $description = 'Rebuild a bounded batch of cross-filter statistics from retained events';

    public function handle(Segments $segments): int
    {
        $batch = filter_var($this->option('batch'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($batch === false) {
            $this->error('Batch must be between 1 and 1000.');

            return self::FAILURE;
        }
        $this->info('Rebuilt '.$segments->rebuild($batch).' events.');

        return self::SUCCESS;
    }
}
