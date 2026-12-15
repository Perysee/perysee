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

namespace App\Updates;

/**
 * What the person starting an update chose.
 */
final readonly class UpdateOptions
{
    /**
     * @param  ?string  $version  a specific release tag; the latest stable release when null
     * @param  ?string  $archive  a release archive already downloaded, for a server that cannot reach GitHub
     * @param  ?string  $sha256  the published checksum of that archive
     * @param  string  $dump  "auto", "native", "php" or "external"
     * @param  ?string  $dumpFile  the dump made by hand when $dump is "external"
     */
    public function __construct(
        public ?string $version = null,
        public ?string $archive = null,
        public ?string $sha256 = null,
        public string $dump = 'auto',
        public ?string $dumpFile = null,
    ) {}
}
