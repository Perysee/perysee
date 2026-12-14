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

namespace App\Mail;

use App\Mail\Outbox\QueuedMail;
use App\Modules\BrandName;
use App\Modules\Notifications\Notification;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A plain-text message that a module asked the e-mail channel to send, through the outgoing queue. */
class ModuleNotificationMail extends Mailable implements QueuedMail
{
    public function __construct(public Notification $notification, public string $appName) {}

    public static function fromPayload(array $payload): Mailable
    {
        $url = $payload['url'] ?? null;
        $notification = new Notification((string) ($payload['subject'] ?? ''), (string) ($payload['body'] ?? ''), (string) ($payload['level'] ?? 'info'), is_string($url) ? $url : null);

        return new self($notification, app(BrandName::class)->for(null));
    }

    public function envelope(): Envelope
    {
        $prefix = match ($this->notification->level) {
            'critical' => '[Critical] ',
            'warning' => '[Warning] ',
            default => '',
        };

        return new Envelope(subject: $prefix.($this->notification->subject !== '' ? $this->notification->subject : 'Notification from '.$this->appName));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.module-notification');
    }
}
