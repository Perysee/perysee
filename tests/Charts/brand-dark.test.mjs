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

import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { accentCss } from "../../resources/js/branding.mjs";

const theme = JSON.parse(readFileSync(new URL("../../resources/js/brand-theme.json", import.meta.url)));
const fixture = JSON.parse(readFileSync(new URL("../fixtures/accent-css.json", import.meta.url)));
const BRANDS = { red: "#D92D20", green: "#16A34A", violet: "#7C3AED", nearBlack: "#0B0B12", nearWhite: "#F7F7F2", yellow: "#FFE600" };

function blocks(css) {
    const out = {};
    for (const [, selector, body] of css.matchAll(/([.:a-z]+)\{([^}]*)\}/g)) {
        out[selector] = Object.fromEntries(body.split(";").filter(Boolean).map((d) => {
            const i = d.indexOf(":");
            return [d.slice(0, i), d.slice(i + 1)];
        }));
    }
    return out;
}
function rgb(value, tokens) {
    if (/^var\([^()]+\)$/.test(value)) return rgb(tokens[value.slice(4, -1)], tokens);
    if (value.startsWith("#")) return value.slice(1).match(/../g).slice(0, 3).map((v) => parseInt(v, 16));
    const [, first, percent, second] = value.match(/^color-mix\(in srgb, (#[\da-f]+|var\(--[\w-]+\)) ([\d.]+)%, (#[\da-f]+)\)$/i) || [];
    assert.ok(first, `Unsupported color: ${value}`);
    const w = Number(percent) / 100;
    return rgb(first, tokens).map((c, i) => c * w + rgb(second, tokens)[i] * (1 - w));
}
function luminance(color) {
    const l = color.map((v) => v / 255).map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
    return l[0] * 0.2126 + l[1] * 0.7152 + l[2] * 0.0722;
}
function ratio(a, b, tokens) {
    const x = luminance(rgb(a, tokens)), y = luminance(rgb(b, tokens));
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
}
function tokensFor(mode, accent) {
    const css = blocks(accentCss(accent));
    return { ...theme.style.tokens[mode], ...css[":root"], ...(mode === "dark" ? css[".dark"] : {}) };
}

test("with a red brand, none of the navy values of the dark theme reaches the page", () => {
    const dark = accentCss(BRANDS.red).match(/\.dark\{[^}]*\}/)[0].toUpperCase();
    const navy = Object.values(theme.style.tokens.dark)
        .flatMap((v) => String(v).match(/#[0-9A-F]{6}/gi) ?? [])
        .map((hex) => hex.toUpperCase())
        .filter((hex) => { const [r, g, b] = rgb(hex, {}); return b - r > 12; });
    assert.ok(navy.includes("#070B14") && navy.includes("#1C263A"), "the navy list is read from the theme");
    for (const hex of navy) assert.ok(!dark.includes(hex), `${hex} is still in the dark override`);
    const palette = Object.values(theme.palettes.brand.shades).map((h) => h.toUpperCase());
    for (const hex of palette.filter((h) => h !== "#0066CC")) assert.ok(!accentCss(BRANDS.red).toUpperCase().includes(hex), `${hex} of the blue palette`);
});

test("without a brand colour nothing is overridden", () => {
    assert.equal(accentCss(null), "");
    assert.equal(accentCss(""), "");
});

test("dark backgrounds and borders are tinted by the brand and keep the order of the levels", () => {
    for (const accent of Object.values(BRANDS)) {
        const t = tokensFor("dark", accent);
        for (const key of ["--ui-bg", "--ui-bg-workspace", "--ui-bg-elevated", "--ui-bg-panel", "--ui-bg-muted", "--ui-bg-accented", "--ui-border", "--brand-subtle", "--brand-hero", "--brand-line", "--brand-art", "--brand-warn-bg"]) {
            assert.notEqual(t[key], theme.style.tokens.dark[key], `${accent} ${key}`);
        }
        const l = (k) => luminance(rgb(t[k], t));
        assert.ok(l("--ui-bg-workspace") < l("--ui-bg"), `${accent} workspace under background`);
        assert.ok(l("--ui-bg") < l("--ui-bg-elevated"), `${accent} elevated above background`);
        assert.ok(l("--ui-bg-elevated") < l("--ui-bg-muted"), `${accent} muted above elevated`);
        assert.ok(l("--ui-bg-muted") < l("--ui-bg-accented"), `${accent} accented above muted`);
        assert.ok(l("--ui-border-muted") < l("--ui-border"), `${accent} quiet border`);
    }
});

test("the brand palette follows the colour in both modes, lighter towards 50 and darker towards 950", () => {
    const root = blocks(accentCss(BRANDS.green))[":root"];
    assert.equal(root["--color-brand-500"].toUpperCase(), BRANDS.green);
    const steps = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950].map((s) => luminance(rgb(root[`--color-brand-${s}`], {})));
    for (let i = 1; i < steps.length; i++) assert.ok(steps[i] < steps[i - 1], `step ${i}`);
});

for (const [name, accent] of Object.entries(BRANDS)) {
    for (const mode of ["light", "dark"]) {
        test(`${mode} stays readable with the ${name} brand`, () => {
            const t = tokensFor(mode, accent);
            for (const text of ["--ui-text", "--ui-text-muted", "--ui-text-dimmed", "--ui-text-highlighted"]) {
                for (const surface of ["--ui-bg", "--ui-bg-muted", "--ui-bg-elevated", "--ui-bg-accented", "--brand-subtle", "--ui-bg-panel", "--ui-bg-overlay"]) {
                    assert.ok(ratio(t[text], t[surface], t) >= 4.5, `${text} on ${surface}: ${ratio(t[text], t[surface], t).toFixed(2)}`);
                }
            }
            for (const surface of ["--ui-bg", "--ui-bg-elevated", "--ui-bg-muted"]) {
                assert.ok(ratio(t["--ui-primary"], t[surface], t) >= 3, `primary on ${surface}: ${ratio(t["--ui-primary"], t[surface], t).toFixed(2)}`);
            }
            if (["nearWhite", "nearBlack", "yellow"].includes(name)) {
                assert.ok(ratio("#FFFFFF", t["--brand-action"], t) >= 4.5, `white label on the action: ${ratio("#FFFFFF", t["--brand-action"], t).toFixed(2)}`);
            } else {
                assert.equal(t["--brand-action"], accent, "a usable brand colour is kept for buttons");
            }
            assert.ok(ratio(t["--ui-border-accented"], t["--ui-bg-elevated"], t) >= 3, "control boundary");
        });
    }
}

test("a very light or very dark brand only tints the backgrounds: the texts stay neutral", () => {
    for (const accent of [BRANDS.nearWhite, BRANDS.nearBlack]) {
        const css = blocks(accentCss(accent));
        for (const block of Object.values(css)) {
            for (const key of ["--ui-text", "--ui-text-muted", "--ui-text-dimmed", "--ui-text-highlighted"]) {
                if (block[key]) {
                    const [r, g, b] = rgb(block[key], {});
                    assert.ok(Math.max(r, g, b) - Math.min(r, g, b) <= 4, `${accent} ${key} ${block[key]} is grey`);
                }
            }
        }
        assert.notEqual(css[":root"]["--ui-primary"].toUpperCase(), accent, `${accent} is not used as a text colour`);
    }
});

test("the PHP renderer and this one share a fixture, so the first paint matches the client", () => {
    for (const [accent, css] of Object.entries(fixture)) assert.equal(accentCss(accent === "none" ? null : accent), css, accent);
    assert.ok(Object.keys(fixture).length >= 6);
});
