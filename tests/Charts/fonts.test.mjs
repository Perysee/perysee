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
import { existsSync, readFileSync } from 'node:fs';

const asset = (path) => new URL(`../../${path}`, import.meta.url);
const css = readFileSync(asset('resources/css/brand.css'), 'utf8');

test('the interface text and mono fonts are served by the instance itself', () => {
    const sources = [...css.matchAll(/@font-face\{[^}]*font-family:"([^"]+)"[^}]*url\(([^)]+)\)/g)];

    assert.deepEqual([...new Set(sources.map(([, family]) => family))].sort(), ['JetBrains Mono', 'Manrope', 'Rethink Sans']);
    for (const [, , path] of sources) {
        assert.match(path, /^\/fonts\/[a-z-]+\.woff2$/);
        assert.ok(existsSync(asset(`public${path}`)), `Missing font file: ${path}`);
    }
    assert.match(css, /--font-sans:"Rethink Sans",/);
    assert.match(css, /--font-mono:"JetBrains Mono",/);
    assert.doesNotMatch(css, /fonts\.(googleapis|gstatic)|Aspekta/);
});

test('each shipped font keeps its license', () => {
    for (const name of ['Manrope-LICENSE', 'RethinkSans-LICENSE', 'JetBrainsMono-LICENSE']) {
        assert.match(readFileSync(asset(`public/fonts/${name}`), 'utf8'), /SIL Open Font License/);
    }
});

test('the Perysee name beside the mark is set in the title face, a white label name is not', () => {
    const logo = readFileSync(asset('resources/js/Components/BrandLogo.vue'), 'utf8');

    assert.match(logo, /<span v-else-if="!custom" class="brand-name">Perysee<\/span>/);
    assert.doesNotMatch(logo, /<span v-if="renamed" class="brand-name"/);
    assert.match(css, /\.brand-name\{font-family:var\(--font-heading\);font-weight:700;letter-spacing:-\.03em\}/);
});

test('titles keep the title face against the rules of the screens, which are a class and an element', () => {
    assert.match(css, /:root:root :is\(h1,h2,h3\)\{font-family:var\(--font-heading\);font-weight:400\}/);
});

test('no screen rule sets a title back in the text face', () => {
    const ui = readFileSync(asset('resources/css/ui.css'), 'utf8');

    assert.doesNotMatch(ui, /\.sheet :where\([^)]*\bh[123]\b[^)]*\)[^{]*\{\s*font-family: var\(--font-sans\)/);
    assert.match(ui, /\.settings-section-head h2 \{[^}]*font-family: var\(--font-heading\) !important;[^}]*font-weight: 400 !important;/);
});

test('a card title keeps the shared weight', () => {
    const ui = readFileSync(asset('resources/css/ui.css'), 'utf8');

    assert.match(ui, /\[data-slot="header"\] h3 \{[^}]*font-size: 14px;\s*font-weight: 400;/);
});
