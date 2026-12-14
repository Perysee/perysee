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

/**
 * An address that passed {@see OutboundUrl::check()}, with the IP addresses the request must connect to.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::OUTBOUND_SINCE}.
 */
final readonly class ResolvedUrl
{
    /** @param list<string> $ips */
    public function __construct(public string $url, public string $host, public int $port, public array $ips) {}
}
