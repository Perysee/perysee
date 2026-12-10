<?php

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
