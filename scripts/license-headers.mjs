#!/usr/bin/env node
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

// The licence header LICENSING.md announces on every source file of the core.
// `node scripts/license-headers.mjs` lists the files without it; `--write` adds it.
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

export const ROOT = join(import.meta.dirname, '..');
export const SPDX = 'SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception';

const NOTICE = [
    'This file is part of Perysee.',
    '',
    'Copyright (C) 2026 Matteo Ribardière',
    SPDX,
    '',
    'Perysee is free software: you can redistribute it and/or modify it under',
    'the terms of the GNU Affero General Public License version 3, with the',
    'Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.',
];

const SOURCE = /\.(php|js|mjs|ts|vue)$/;
// Built output, generated data, test fixtures and dependencies are not written by hand.
const SKIPPED = [/^(vendor|node_modules)\//, /^public\/tracker\//, /\.generated\./, /\/fixtures?\//i];

export function sourceFiles() {
    const tracked = execFileSync('git', ['ls-files'], { cwd: ROOT, encoding: 'utf8' }).split('\n');
    return tracked.filter((file) => (SOURCE.test(file) || file === 'artisan') && !SKIPPED.some((rule) => rule.test(file)));
}

export function hasHeader(content) {
    // A line of the comment itself, not a mention of the identifier in code.
    return content.split('\n', 20).some((line) => line.trim().replace(/^\*\s*/, '') === SPDX);
}

function block(file) {
    if (file.endsWith('.blade.php')) return ['{{--', ...NOTICE.map((line) => (line ? `  ${line}` : '')), '--}}'].join('\n');
    if (file.endsWith('.vue')) return ['<!--', ...NOTICE.map((line) => (line ? `  ${line}` : '')), '-->'].join('\n');
    return ['/**', ...NOTICE.map((line) => (line ? ` * ${line}` : ' *')), ' */'].join('\n');
}

export function addHeader(file, content) {
    if (hasHeader(content)) return content;
    const header = block(file);
    if (file.endsWith('.blade.php') || file.endsWith('.vue')) return `${header}\n${content}`;

    const lines = content.split('\n');
    let start = 0;
    if (lines[0]?.startsWith('#!')) start = 1;
    if (file.endsWith('.php') || file === 'artisan') {
        if (!lines[start]?.startsWith('<?php')) throw new Error(`${file}: no <?php opening tag on line ${start + 1}`);
        start += 1;
        // Keep the blank line that follows the opening tag; the header comes after it.
        const rest = lines.slice(start).join('\n').replace(/^\n+/, '');
        return `${lines.slice(0, start).join('\n')}\n\n${header}\n\n${rest}`;
    }
    const rest = lines.slice(start).join('\n').replace(/^\n+/, '');
    return `${[...lines.slice(0, start), header].join('\n')}\n\n${rest}`;
}

if (process.argv[1] === import.meta.filename) {
    const write = process.argv.includes('--write');
    const missing = sourceFiles().filter((file) => !hasHeader(readFileSync(join(ROOT, file), 'utf8')));
    for (const file of missing) {
        if (write) writeFileSync(join(ROOT, file), addHeader(file, readFileSync(join(ROOT, file), 'utf8')));
        console.log(`${write ? 'added' : 'missing'} ${file}`);
    }
    if (!write && missing.length) process.exit(1);
}
