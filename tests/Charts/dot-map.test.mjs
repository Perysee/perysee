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
