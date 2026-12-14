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
import { join } from 'node:path';
import { ROOT, SPDX, addHeader, hasHeader, sourceFiles } from '../../scripts/license-headers.mjs';

test('every source file of the core carries the licence header that LICENSING.md announces', () => {
    const files = sourceFiles();
    assert.ok(files.length > 500, `expected the sources of the core, found ${files.length} files`);
    const missing = files.filter((file) => !hasHeader(readFileSync(join(ROOT, file), 'utf8')));
    assert.deepEqual(missing, [], 'run `node scripts/license-headers.mjs --write`');
});

test('generated files and dependencies are left alone', () => {
    const files = sourceFiles();
    assert.ok(!files.some((file) => /^(vendor|node_modules)\//.test(file)));
    assert.ok(!files.includes('public/tracker/lueur.v1.js'));
    assert.ok(!files.some((file) => file.includes('.generated.')));
    assert.ok(!files.some((file) => /\/fixtures?\//i.test(file)));
});

test('the header goes after the PHP opening tag and a shebang, before any code', () => {
    const php = addHeader('app/Thing.php', '<?php\n\nnamespace App;\n');
    assert.match(php, /^<\?php\n\n\/\*\*\n \* This file is part of Perysee\./);
    assert.match(php, /\*\/\n\nnamespace App;\n$/);

    const artisan = addHeader('artisan', '#!/usr/bin/env php\n<?php\n\nuse Foo;\n');
    assert.match(artisan, /^#!\/usr\/bin\/env php\n<\?php\n\n\/\*\*/);

    const script = addHeader('scripts/a.mjs', '#!/usr/bin/env node\nimport fs from "node:fs";\n');
    assert.match(script, /^#!\/usr\/bin\/env node\n\/\*\*\n/);
    assert.match(script, /\*\/\n\nimport fs/);

    assert.match(addHeader('resources/js/A.vue', '<script setup>\n</script>\n'), /^<!--\n  This file is part of Perysee\.[\s\S]*-->\n<script setup>/);
    assert.match(addHeader('resources/views/a.blade.php', '<a>x</a>\n'), /^\{\{--\n  This file is part of Perysee\.[\s\S]*--\}\}\n<a>x<\/a>/);
    for (const out of [php, artisan, script]) assert.ok(out.includes(SPDX));
});

test('adding the header twice changes nothing', () => {
    const once = addHeader('app/Thing.php', '<?php\n\nnamespace App;\n');
    assert.equal(addHeader('app/Thing.php', once), once);
});
