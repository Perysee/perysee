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

/** Sends the outgoing e-mail queue (ADR 016). Every minute from the tick; without a queued message, no query. */
final class SendQueuedMail extends Command
{
    protected $signature = 'perysee:mail-queue {--limit=20 : Maximum messages sent by this pass}';

    protected $description = 'Send queued e-mails within the hourly cap';

    public function handle(OutboxDelivery $delivery): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        if ($limit === false) {
            $this->error('Use a limit between 1 and 500.');

            return self::FAILURE;
        }
        $result = $delivery->run($limit);
        if ($result['sent'] + $result['failed'] + $result['retried'] > 0) {
            $this->info("Sent {$result['sent']}, retried later {$result['retried']}, failed {$result['failed']}.");
        }

        return self::SUCCESS;
    }
}
