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
import { cumulative, endDot, stepArea, stepPath, stepPoints } from "../../resources/js/charts/steps.mjs";

const box = { x: 1, y: 0, width: 30, height: 20, max: 10 };

test("a series is one smooth curve through the middle of each day, flat over the edges", () => {
    assert.deepEqual(stepPoints([3, 5]), [[0, 3], [0.5, 3], [1.5, 5], [2, 5]]);
    const path = stepPath([5, 10, 0], box);
    assert.ok(path.startsWith("M1.0 10.0C"), path);
    assert.ok(path.endsWith("31.0 20.0"), path);
    assert.doesNotMatch(path, /[HV]/, "no step any more");
});

test("the curve never dips below zero nor rises above the highest day", () => {
    const heights = [...stepPath([0, 10, 0, 0, 10, 10, 0], box).matchAll(/(-?[\d.]+) (-?[\d.]+)/g)].map((pair) => Number(pair[2]));
    assert.ok(heights.every((y) => y >= 0 && y <= 20), heights.join(" "));
});

test("a day without a measure breaks the line instead of drawing a zero", () => {
    assert.equal(stepPath([5, null, 5], box).match(/M/g).length, 2);
    assert.deepEqual(stepPoints([1, null]), [[0, 1], [0.5, 1], [1, 1], [1.5, null]]);
});

test("the area closes on the baseline under each run of measured days", () => {
    const area = stepArea([5, 10], box);
    assert.ok(area.startsWith("M1.0 10.0C"), area);
    assert.ok(area.endsWith("V20.0H1.0Z"), area);
});

test("the dot of the present sits at the right end of the last known step", () => {
    assert.deepEqual(endDot([5, 10], box), { x: 31, y: 0, index: 1 });
    assert.equal(endDot([5, null], box).index, 0);
    assert.equal(endDot([null], box), null);
});

test("a running total adds day after day and counts a missing day as nothing", () => {
    assert.deepEqual(cumulative([2, null, 3]), [2, 2, 5]);
});
