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

namespace App\Console\Commands;

use App\Mail\Outbox\OutboxDelivery;
use Illuminate\Console\Command;

/** Deletes sent e-mails after 7 days and failed ones after 30, and wakes the queue if its marker was lost (ADR 016). */
final class PruneOutbox extends Command
{
    protected $signature = 'perysee:prune-outbox {--limit=1000 : Maximum rows deleted per batch}';

    protected $description = 'Delete old sent and failed e-mails from the outgoing queue';

    public function handle(OutboxDelivery $delivery): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
        if ($limit === false) {
            $this->error('Use a limit between 1 and 10000.');

            return self::FAILURE;
        }
        $result = $delivery->prune($limit);
        if ($result['deleted'] > 0) {
            $this->info("Removed {$result['deleted']} e-mails from the outgoing queue.");
        }

        return self::SUCCESS;
    }
}
