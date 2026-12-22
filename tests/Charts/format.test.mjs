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
import { changeOf, count, percent, ratio, signedPercent } from "../../resources/js/format.mjs";

test("figures are grouped, and a missing one is a dash, never a zero", () => {
    assert.equal(count(6494), "6,494");
    assert.equal(count(null), "—");
    assert.equal(ratio(2.1337), "2.13");
    assert.equal(ratio(undefined), "—");
    assert.equal(percent(29.6, 1), "29.6 %");
});

test("a change always carries its sign and a no-break space before the percent", () => {
    assert.equal(signedPercent(29.4), "+29 %");
    assert.equal(signedPercent(-28), "-28 %");
    assert.equal(signedPercent(0.2), "0 %");
    assert.equal(signedPercent(null), "");
});

test("the change between two figures is unknown when the base is zero", () => {
    assert.equal(changeOf(130, 100), 30);
    assert.equal(changeOf(5, 0), null);
});
