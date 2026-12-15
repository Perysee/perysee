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

use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Contracts\Http\Kernel;

// usage: two-factor-child.php <user id> <code>
require dirname(__DIR__).'/bootstrap-mariadb.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['session.driver' => 'array', 'cache.default' => 'array']);
$user = User::findOrFail((int) $argv[1]);
fwrite(STDOUT, "READY\n");
fflush(STDOUT);
fwrite(STDOUT, json_encode(['method' => app(TwoFactor::class)->verifyChallenge($user, $argv[2])], JSON_THROW_ON_ERROR));
