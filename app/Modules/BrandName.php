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

namespace App\Modules;

use App\Models\Website;

/**
 * The product name an e-mail signs with: the brand a module gives the site (or the instance when there is no site),
 * else the application name.
 */
final class BrandName
{
    public function __construct(private ModuleExtensions $extensions) {}

    public function for(?Website $site): string
    {
        $name = $this->extensions->branding($site)['name'];

        return $name !== ModuleExtensions::DEFAULT_BRANDING['name'] ? $name : (string) config('app.name');
    }
}
