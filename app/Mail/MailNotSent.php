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

/**
 * A message could not be handed to the mail server. It carries no server text and no previous exception on purpose:
 * the details were reported once, stripped of anything that looks like a credential.
 */
class MailNotSent extends \RuntimeException
{
    public function __construct(public readonly string $category = 'other')
    {
        parent::__construct('The e-mail could not be sent.');
    }
}
