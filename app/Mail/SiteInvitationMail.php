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

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent synchronously (no queue worker is assumed on shared hosting). */
class SiteInvitationMail extends Mailable
{
    public function __construct(
        public string $url,
        public string $siteName,
        public string $role,
        public ?string $inviter,
        public string $expiresOn,
        public string $appName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You have been invited to '.$this->siteName.' on '.$this->appName);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.site-invitation');
    }
}
