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
import { bubbles, landDots, project } from "../../resources/js/home/world-dots.mjs";

test("the map is an equirectangular grid of 1200 by 470, from 84 north to 58 south", () => {
    assert.deepEqual(project(-180, 84), [0, 0]);
    assert.deepEqual(project(180, -58), [1200, 470]);
    const [x, y] = project(2.2, 46.6);
    assert.ok(Math.abs(x - 607) < 1 && Math.abs(y - 123.8) < 1, `France lands at ${x}, ${y}`);
});

test("the land is drawn with dots of 6 px on a 10 px grid, as one path", () => {
    assert.match(landDots, /^M\d+ \d+h6v6h-6z/);
    assert.ok(landDots.length > 8000, "a continent-sized path");
    assert.ok(!landDots.includes("NaN"));
});

test("a bubble is placed at the country, sized by its share, the biggest keeping the largest radius", () => {
    const placed = bubbles([{ value: "FR", count: 360 }, { value: "US", count: 170 }, { value: "ZZ", count: 5 }], 1000);

    assert.deepEqual(placed.map((bubble) => bubble.code), ["FR", "US"], "an unknown code is left out");
    assert.ok(placed[0].r > placed[1].r);
    assert.ok(placed[0].r <= 27 && placed[1].r >= 4);
    assert.ok(Math.abs(placed[0].x - 607) < 15, "France is where it should be");
});

test("nothing to place gives no bubble", () => {
    assert.deepEqual(bubbles([], 0), []);
});

test("the radius follows the square root of the share, from 27 px for the busiest, as drawn", () => {
    const placed = bubbles([{ value: "FR", count: 360 }, { value: "US", count: 170 }, { value: "DE", count: 80 }], 1000);
    const radius = Object.fromEntries(placed.map((bubble) => [bubble.code, bubble.r]));

    assert.equal(radius.FR, 27);
    assert.ok(Math.abs(radius.US - 20.3) < 0.8, `US ${radius.US}`);
    assert.ok(Math.abs(radius.DE - 15.4) < 0.8, `DE ${radius.DE}`);
});

test("the largest bubbles are drawn first so that the small ones stay on top where countries are close", () => {
    const placed = bubbles([{ value: "DE", count: 10 }, { value: "FR", count: 400 }, { value: "BE", count: 40 }], 1000);

    assert.deepEqual(placed.map((bubble) => bubble.code), ["FR", "BE", "DE"]);
});
