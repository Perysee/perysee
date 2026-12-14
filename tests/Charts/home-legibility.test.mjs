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

test("every text of the blue funnel tile is light, its figure included", () => {
    // The shared metric value is dark ink: the blue tile has to say otherwise for it.
    assert.match(css, /\.fun-tile\.is-brand \.metric-value\{color:#fff\}/);
});

test("the age of a live event stays on one line, up to two digits of minutes", () => {
    const [, rule] = css.match(/\.sh-feed li span:first-child\{([^}]*)\}/);
    const width = Number(rule.match(/width:(\d+)px/)[1]);

    // "29 min" is six characters of the 10.5px mono face, 6.3px each.
    assert.ok(width >= 6 * 6.3, `the column is ${width}px`);
    assert.match(rule, /white-space:nowrap/);
});
