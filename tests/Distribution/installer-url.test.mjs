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

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

// get.perysee.com itself (the redirections) is maintained and tested in Perysee/web, infra/get.
test('the installer built by a release downloads from the versioned redirect', () => {
    const builder = readFileSync(resolve('scripts/build-release.php'), 'utf8');
    assert.match(builder, /'https:\/\/get\.perysee\.com\/releases\/'\.\$version/);
});
