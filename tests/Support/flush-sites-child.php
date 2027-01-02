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
use App\Analytics\Ingestion\SiteCache;
use Illuminate\Contracts\Console\Kernel;

// Another PHP process that changed a site: it only renews the generation in the file cache given to it.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['cache.default' => 'file', 'cache.stores.file.path' => $argv[1], 'cache.stores.file.lock_path' => $argv[1]]);
SiteCache::flush();
