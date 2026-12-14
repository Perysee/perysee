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

const css = readFileSync(new URL("../../resources/css/home.css", import.meta.url), "utf8");

// Everything that moves on the site home is declared inside one block that only applies when the visitor has not
// asked for less motion: nothing to switch off, nothing that can slip out.
const motion = css.slice(css.indexOf("@media (prefers-reduced-motion: no-preference){"));

test("the entry animations live in the no-preference block of the stylesheet", () => {
    for (const rule of [".sh-tile{animation", ".sh-draw{animation", ".sh-bar{", ".sh-bubble{", ".sh-ring-fg{animation", ".share-bar i{"]) {
        assert.ok(motion.includes(rule), `missing the entry animation of ${rule}`);
    }
});

test("no entry animation is declared outside of it", () => {
    const outside = css.slice(0, css.indexOf("@media (prefers-reduced-motion: no-preference){"));

    assert.doesNotMatch(outside, /\.sh-(tile|draw|bar|bubble|ring-fg)\s*\{[^}]*animation:/);
    assert.doesNotMatch(outside, /\.share-bar i\s*\{[^}]*animation:/);
});

test("the pulses that already ran are switched off for visitors who ask for less motion", () => {
    assert.match(css, /prefers-reduced-motion: reduce\)\{.*\.sh-ping\{display:none\}/s);
});
