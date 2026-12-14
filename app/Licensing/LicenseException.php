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

namespace App\Licensing;

use RuntimeException;

/** A licensing step that did not work; the message is written for an administrator. */
final class LicenseException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $revoked = false)
    {
        parent::__construct($message);
    }
}
