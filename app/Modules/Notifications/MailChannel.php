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

namespace App\Modules\Notifications;

use App\Mail\InstanceMailer;
use App\Mail\Outbox\Outbox;
use App\Modules\Contracts\NotificationChannel;
use InvalidArgumentException;

/**
 * The Core's own channel, "core.mail": a plain-text message through the instance mail settings (ADR 003). The target is an
 * e-mail address. Since 0.15.0 the message goes through the outgoing queue (ADR 016): a successful send means "queued".
 */
final class MailChannel implements NotificationChannel
{
    public function __construct(private readonly InstanceMailer $mailer, private readonly Outbox $outbox) {}

    public function label(): string
    {
        return 'E-mail';
    }

    public function configured(): bool
    {
        return $this->mailer->configured();
    }

    public function send(Notification $notification, string $target): void
    {
        if (filter_var($target, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('The target of the e-mail channel must be an e-mail address.');
        }
        $this->outbox->queueNotification('core', $target, $notification);
    }
}
