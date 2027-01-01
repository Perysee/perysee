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

import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";

const page = readFileSync(new URL("../../resources/js/Components/SiteOnboardingPage.vue", import.meta.url), "utf8");

test("the setup steps are three bars, each named and numbered, as designed", () => {
    assert.doesNotMatch(page, /UStepper/);
    assert.match(page, /<ol aria-label="Steps" class="grid grid-cols-3/);
    assert.match(page, /\{\{ index \+ 1 \}\}\. \{\{ item\.label \}\}/);
    assert.match(page, /:aria-current="step === item\.key \? 'step' : undefined"/);
});
