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

test("each day is one step of the same width, centred on its day and never smoothed", () => {
    assert.deepEqual(stepPoints([3, 5]), [[0, 3], [1, 3], [1, 5], [2, 5]]);
    // 3 days over 30 px: 10 px each, riser at the edge between two days, no curve command at all.
    const path = stepPath([5, 10, 0], box);
    assert.equal(path, "M1.0 10.0H11.0V0.0H21.0V20.0H31.0");
    assert.doesNotMatch(path, /[CQSTA]/);
});

test("a day without a measure breaks the line instead of drawing a zero", () => {
    assert.equal(stepPath([5, null, 5], box), "M1.0 10.0H11.0M21.0 10.0H31.0");
    assert.deepEqual(stepPoints([1, null]), [[0, 1], [1, 1], [1, null], [2, null]]);
});

test("the area closes on the baseline, from the first known step to the last", () => {
    assert.equal(stepArea([5, 10], box), "M1.0 10.0H16.0V0.0H31.0V20.0H1.0Z");
});

test("the dot of the present sits at the right end of the last known step", () => {
    assert.deepEqual(endDot([5, 10], box), { x: 31, y: 0, index: 1 });
    assert.equal(endDot([5, null], box).index, 0);
    assert.equal(endDot([null], box), null);
});

test("a running total adds day after day and counts a missing day as nothing", () => {
    assert.deepEqual(cumulative([2, null, 3]), [2, 2, 5]);
});
