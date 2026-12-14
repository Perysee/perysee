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

namespace Tests\Support;

/**
 * Laravel's test client does not send the session cookie back, so the session id changes on every request
 * (its data is merged in memory). Tests about the id itself call browser() to behave like a real browser.
 */
trait KeepsSessionCookie
{
    protected function browser(): static
    {
        return $this->withCookie(session()->getName(), session()->getId());
    }
}
