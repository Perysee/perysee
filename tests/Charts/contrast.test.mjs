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

const theme = JSON.parse(readFileSync(new URL('../../resources/js/brand-theme.json', import.meta.url)));
function rgb(value, tokens) {
    if (/^var\([^()]+\)$/.test(value)) return rgb(tokens[value.slice(4, -1)], tokens);
    if (value.startsWith('#')) return value.slice(1).match(/../g).slice(0, 3).map(v => parseInt(v, 16));
    const [, first, percent, second] = value.match(/^color-mix\(in srgb, (#[\da-f]+|var\(--[\w-]+\)) ([\d.]+)%, (#[\da-f]+)\)$/i) || [];
    assert.ok(first, `Unsupported color: ${value}`);
    const weight = Number(percent) / 100;
    return rgb(first, tokens).map((c, i) => c * weight + rgb(second, tokens)[i] * (1 - weight));
}
function luminance(color) {
    const linear = color.map(v => v / 255).map(v => v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
    return linear[0] * 0.2126 + linear[1] * 0.7152 + linear[2] * 0.0722;
}
function check(foreground, background, tokens, minimum, label) {
    const a = luminance(rgb(foreground, tokens)), b = luminance(rgb(background, tokens));
    const ratio = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    assert.ok(ratio >= minimum, `${label}: ${ratio.toFixed(2)}:1, expected ${minimum}:1`);
}
for (const mode of ['light', 'dark']) {
    const tokens = theme.style.tokens[mode];
    test(`${mode} dashboard labels stay readable on every report surface`, () => {
        for (const text of ['--ui-text', '--ui-text-muted', '--ui-text-dimmed', '--ui-text-highlighted']) {
            for (const surface of ['--ui-bg', '--ui-bg-muted', '--ui-bg-elevated', '--ui-bg-accented', '--brand-subtle']) {
                check(tokens[text], tokens[surface], tokens, 4.5, `${text} on ${surface}`);
            }
        }
        check(tokens['--ui-text-inverted'], tokens['--ui-bg-inverted'], tokens, 7, 'Inverted selection');
    });
    test(`${mode} chart lines and active indicators remain distinct from dashboard surfaces`, () => {
        for (const surface of ['--ui-bg', '--ui-bg-elevated', '--ui-bg-muted']) {
            check(tokens['--ui-primary'], tokens[surface], tokens, 3, `Chart on ${surface}`);
        }
        check('#FFFFFF', tokens['--brand-action'] || tokens['--ui-primary'], tokens, 4.5, 'Solid action label');
        check(tokens['--ui-border-accented'], tokens['--ui-bg-elevated'], tokens, 3, 'Control boundary');
    });
}

for (const mode of ['light', 'dark']) {
    const tokens = theme.style.tokens[mode];
    test(`${mode} separates workspace, panels and floating surfaces without using control borders as dividers`, () => {
        for (const key of ['--ui-bg-workspace', '--ui-bg-panel', '--ui-bg-overlay']) {
            assert.ok(tokens[key], `Missing surface role: ${key}`);
            check(tokens['--ui-text-muted'], tokens[key], tokens, 4.5, `Secondary text on ${key}`);
        }
        const workspace = luminance(rgb(tokens['--ui-bg-workspace'], tokens));
        const panel = luminance(rgb(tokens['--ui-bg-panel'], tokens));
        const overlay = luminance(rgb(tokens['--ui-bg-overlay'], tokens));
        assert.ok(panel > workspace, 'Panels should rise above the workspace');
        assert.ok(overlay >= panel, 'Floating surfaces should not be darker than panels');
        const surface = luminance(rgb(tokens['--ui-bg-panel'], tokens));
        const divider = Math.abs(luminance(rgb(tokens['--ui-border'], tokens)) - surface);
        const control = Math.abs(luminance(rgb(tokens['--ui-border-accented'], tokens)) - surface);
        assert.ok(divider < control, 'Decorative dividers should be quieter than interactive boundaries');
    });
}

for (const mode of ['light', 'dark']) {
    test(`${mode} refreshed brand mark and action labels retain usable contrast`, () => {
        const tokens = theme.style.tokens[mode];
        const svg = readFileSync(new URL(`../../public/${mode === 'dark' ? 'logo-dark.svg' : 'logo.svg'}`, import.meta.url), 'utf8');
        const fills = [...svg.matchAll(/<path[^>]+fill="(#[0-9A-Fa-f]{6})"/g)].map(match => match[1]);
        assert.equal(fills.length, 2);
        for (const surface of ['--ui-bg', '--ui-bg-panel', '--ui-bg-overlay']) {
            check(fills[0], tokens[surface], tokens, 4.5, `Brand silhouette on ${surface}`);
        }
        check('#FFFFFF', tokens['--brand-action'], tokens, 4.5, 'Action label');
        check(tokens['--ui-primary'], tokens['--ui-bg-panel'], tokens, 3, 'Chart and focus accent');
    });
}

for (const mode of ['light', 'dark']) {
    test(`${mode} text keeps three distinct roles that stay readable`, () => {
        const tokens = theme.style.tokens[mode];
        const roles = ['--ui-text', '--ui-text-muted', '--ui-text-dimmed'].map(key => luminance(rgb(tokens[key], tokens)));
        const sign = mode === 'light' ? 1 : -1;
        assert.ok(sign * (roles[1] - roles[0]) > 0.01, 'Secondary text should sit one step below primary');
        assert.ok(sign * (roles[2] - roles[1]) > 0.01, 'Muted text should sit one step below secondary');
    });
    test(`${mode} success, warning and error signals differ from the brand accent and from each other`, () => {
        const tokens = theme.style.tokens[mode];
        const keys = ['--ui-primary', '--ui-success', '--ui-warning', '--ui-error'];
        assert.equal(new Set(keys.map(key => tokens[key])).size, keys.length, 'Signals must not share a colour');
        for (const key of keys.slice(1)) {
            for (const surface of ['--ui-bg', '--ui-bg-panel', '--ui-bg-muted', '--ui-bg-overlay']) {
                check(tokens[key], tokens[surface], tokens, 4.5, `${key} on ${surface}`);
            }
        }
    });
}

for (const mode of ['light', 'dark']) {
    const tokens = theme.style.tokens[mode];
    test(`${mode} band, accent labels and warning notices stay readable`, () => {
        for (const key of ['--brand-hero', '--brand-accent', '--brand-warn-bg', '--brand-art', '--brand-band-deep', '--brand-line', '--brand-shadow-up']) {
            assert.ok(tokens[key], `Missing brand role: ${key}`);
        }
        check('#FFFFFF', tokens['--brand-hero'], tokens, 4.5, 'Band label');
        for (const surface of ['--ui-bg', '--ui-bg-panel', '--ui-bg-muted']) {
            check(tokens['--brand-accent'], tokens[surface], tokens, 4.5, `Section label on ${surface}`);
        }
        check(tokens['--ui-warning'], tokens['--brand-warn-bg'], tokens, 4.5, 'Warning notice');
    });
    test(`${mode} band and accent follow the action color, so a white label recolors them`, () => {
        if (mode === 'light') assert.equal(tokens['--brand-hero'], 'var(--brand-action)');
        assert.match(tokens['--brand-accent'], mode === 'light' ? /var\(--brand-action-hover\)/ : /var\(--ui-primary\)/);
    });
}

test('dark surfaces are navy, as in the mockups', () => {
    const tokens = theme.style.tokens.dark;
    for (const key of ['--ui-bg', '--ui-bg-workspace', '--ui-bg-panel', '--ui-bg-muted', '--ui-bg-accented']) {
        const [red, , blue] = rgb(tokens[key], tokens);
        assert.ok(blue > red, `${key} should lean blue`);
    }
});
