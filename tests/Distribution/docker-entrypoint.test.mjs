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
import { chmodSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { spawnSync } from 'node:child_process';

const entrypoint = resolve('docker/docker-entrypoint.sh');

// php is faked: it records every call and fails on the command named by PERYSEE_TEST_PHP_FAIL.
function fixture(t, { installed = true } = {}) {
    const root = mkdtempSync(join(tmpdir(), 'perysee-entrypoint-'));
    t.after(() => rmSync(root, { recursive: true, force: true }));
    const app = join(root, 'app');
    mkdirSync(join(app, 'storage/app/private/installation'), { recursive: true });
    if (installed) writeFileSync(join(app, 'storage/app/private/installation/installed'), '');
    mkdirSync(join(root, 'bin'));
    const php = join(root, 'bin', 'php');
    writeFileSync(php, `#!/bin/sh
echo "$*" >> "$PERYSEE_TEST_PHP_LOG"
[ -n "\${PERYSEE_TEST_PHP_FAIL:-}" ] && [ "$2" = "$PERYSEE_TEST_PHP_FAIL" ] && exit 1
exit 0
`);
    chmodSync(php, 0o755);
    const log = join(root, 'php.log');
    const run = (env = {}) => spawnSync('sh', [entrypoint, 'echo', 'started'], {
        encoding: 'utf8',
        env: { ...process.env, PATH: join(root, 'bin') + ':' + process.env.PATH, PERYSEE_ROOT: app, PERYSEE_TEST_PHP_LOG: log, ...env },
    });
    const calls = () => (existsSync(log) ? readFileSync(log, 'utf8').trim().split('\n').filter(Boolean) : []);
    return { run, calls };
}

test('an installed instance caches its configuration and views at every start, then starts', (t) => {
    if (process.getuid?.() === 0) return t.skip('runs as root: the entrypoint would switch to www-data');
    const f = fixture(t);
    const result = f.run();
    assert.equal(result.status, 0, result.stderr);
    assert.match(result.stdout, /started/);
    assert.deepEqual(f.calls(), ['artisan config:cache --no-interaction', 'artisan view:cache --no-interaction']);
});

test('a first start, before the installation, caches nothing', (t) => {
    const f = fixture(t, { installed: false });
    const result = f.run();
    assert.equal(result.status, 0, result.stderr);
    assert.deepEqual(f.calls(), []);
});

test('caches that cannot be built are cleared and never prevent the start', (t) => {
    if (process.getuid?.() === 0) return t.skip('runs as root: the entrypoint would switch to www-data');
    const f = fixture(t);
    const result = f.run({ PERYSEE_TEST_PHP_FAIL: 'view:cache' });
    assert.equal(result.status, 0, result.stderr);
    assert.match(result.stdout, /started/);
    assert.match(result.stderr, /could not be built/);
    assert.deepEqual(f.calls(), ['artisan config:cache --no-interaction', 'artisan view:cache --no-interaction', 'artisan config:clear --no-interaction', 'artisan view:clear --no-interaction']);
});

test('the caches can be turned off', (t) => {
    const f = fixture(t);
    const result = f.run({ PERYSEE_FRAMEWORK_CACHES: 'false' });
    assert.equal(result.status, 0, result.stderr);
    assert.deepEqual(f.calls(), []);
});
