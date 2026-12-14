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

namespace App\Mail\Outbox;

use App\Modules\ModuleApi;
use Illuminate\Mail\Mailable;

/**
 * A message that can wait in the outgoing queue: it is rebuilt from the JSON data stored with it, at the moment it
 * leaves. The data must hold no secret, and nothing is ever unserialized from the database.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::MAIL_QUEUE_SINCE}.
 */
interface QueuedMail
{
    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): Mailable;
}
