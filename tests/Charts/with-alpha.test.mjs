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
import { withAlpha } from "../../resources/js/charts/theme.mjs";

test("a colour the build shortened is still made transparent", () => {
    assert.equal(withAlpha("#06c", 0.22), "rgba(0,102,204,0.22)");
    assert.equal(withAlpha("#0066CC", 0), "rgba(0,102,204,0)");
    assert.equal(withAlpha("rebeccapurple", 0.5), "rebeccapurple");
});
