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

/*
 * Child of FrameworkCachesTest: shows which classes warm() still autoloads after preload(), with a cached configuration
 * as on a production instance (Dotenv is then not loaded at start-up).
 *
 * Usage: php framework-caches-preload-child.php <cache|warm> <temporary directory>
 * - cache: writes <directory>/config.php from the configuration of <directory>/.env, as config:cache would;
 * - warm: boots with that cache (APP_CONFIG_CACHE), calls preload(), then warm() once with a CLI that succeeds and once
 *   with one that fails, and prints the classes autoloaded during those calls.
 */

use App\Support\CliPhp;
use App\Support\FrameworkCaches;
use Illuminate\Contracts\Console\Kernel;

[, $mode, $directory] = $argv;
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->useEnvironmentPath($directory);
$app->useStoragePath($directory.'/storage');
$app->make(Kernel::class)->bootstrap();

if ($mode === 'cache') {
    file_put_contents($directory.'/config.php', '<?php return '.var_export(array_replace_recursive(config()->all(), [
        'perysee' => ['environment_path' => $directory.'/.env'],
        'view' => ['compiled' => $directory.'/storage/framework/views'],
    ]), true).';'.PHP_EOL);
    exit(0);
}

$php = $directory.'/bin/php';
$app->instance(CliPhp::class, new CliPhp('fpm-fcgi', binDirectory: $directory.'/bin', restricted: true));
$caches = $app->make(FrameworkCaches::class);
$caches->preload();

$requested = [];
spl_autoload_register(function (string $class) use (&$requested): void {
    $requested[] = $class;
}, prepend: true);

file_put_contents($php, "#!/bin/sh\nexit 0\n");
$built = $caches->warm();
file_put_contents($php, "#!/bin/sh\necho 'cannot build' >&2\nexit 1\n");
$lines = [];
$failed = $caches->warm(function (string $line) use (&$lines): void {
    $lines[] = $line;
});

$loaded = array_values(array_filter($requested, fn (string $name): bool => class_exists($name, false) || interface_exists($name, false) || trait_exists($name, false) || enum_exists($name, false)));
echo json_encode(['built' => $built, 'failed' => $failed, 'lines' => $lines, 'autoloaded' => $loaded]);
