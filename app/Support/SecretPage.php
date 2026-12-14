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

namespace App\Support;

use Inertia\Inertia;

/**
 * For a page whose props carry a secret shown once (an API token, a 2FA secret, backup codes). Inertia stores a
 * page's props in the browser's history.state; encrypting the history keeps them unreadable there (the key lives in
 * sessionStorage and goes with the tab), and clearing it makes every earlier entry undecryptable.
 * Call before Ui::render()/Inertia::render().
 */
class SecretPage
{
    public static function guard(): void
    {
        Inertia::encryptHistory();
        Inertia::clearHistory();
    }
}
