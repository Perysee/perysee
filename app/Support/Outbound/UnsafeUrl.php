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

namespace App\Support\Outbound;

use App\Modules\ModuleApi;
use InvalidArgumentException;

/**
 * An address the instance refuses to call. The message names the rule, never the address: it may carry a secret
 * (a webhook token in the path).
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::OUTBOUND_SINCE}.
 */
final class UnsafeUrl extends InvalidArgumentException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(match ($reason) {
            'scheme' => 'Only https addresses are allowed.',
            'credentials' => 'An address may not carry a user name or password.',
            'unresolved' => 'The host name of the address could not be resolved.',
            'private' => 'The address points to a private, local or reserved network.',
            'local_disabled' => 'This instance may not call a service on its own network: only an instance on a VPS can.',
            default => 'The address is not valid.',
        });
    }
}
