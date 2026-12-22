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
import { anchorOf, levels, tintPaths } from "../../resources/js/charts/dot-map.mjs";
import { landDots } from "../../resources/js/home/world-dots.generated.mjs";

test("the busiest country takes the darkest tint and a small one still shows", () => {
    const result = levels([{ value: "FR", count: 400 }, { value: "US", count: 100 }, { value: "DE", count: 1 }, { value: "IT", count: 0 }]);
    assert.equal(result.FR, 5);
    assert.equal(result.US, 3);
    assert.equal(result.DE, 1);
    assert.equal(result.IT, undefined);
});

test("every square of the land is drawn once, in the tint of its country", () => {
    const paths = tintPaths([{ value: "FR", count: 10 }]);
    assert.equal(paths.length, 6);
    assert.equal(paths.join("").length, landDots.length);
    assert.ok(paths[5].length > 0 && paths[5].length < paths[0].length);
});

test("a country the map does not know has no anchor", () => {
    assert.ok(anchorOf("FR"));
    assert.equal(anchorOf("ZZ"), null);
});

test("callouts stay on the map, apart from each other and from the other points", async () => {
    const { placeLabels } = await import("../../resources/js/charts/dot-map.mjs");
    const items = ["FR", "US", "DE", "GB", "CA"].map((code) => ({ code, anchor: anchorOf(code) }));
    const placed = placeLabels(items);

    assert.equal(placed.length, 5);
    for (const [index, label] of placed.entries()) {
        assert.ok(label.rect.x >= 0 && label.rect.y >= 0 && label.rect.x + label.rect.w <= 1200 && label.rect.y + label.rect.h <= 470, `${label.code} inside the map`);
        for (const other of placed.slice(index + 1)) {
            const apart = label.rect.x + label.rect.w <= other.rect.x || other.rect.x + other.rect.w <= label.rect.x || label.rect.y + label.rect.h <= other.rect.y || other.rect.y + other.rect.h <= label.rect.y;
            assert.ok(apart, `${label.code} and ${other.code} do not overlap`);
        }
    }
});
