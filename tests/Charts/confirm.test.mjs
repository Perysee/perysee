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
import { answerConfirm, confirmAction, confirmState } from "../../resources/js/confirm.mjs";

test("without the dialog of the layout, the browser's confirm answers with the title and what it changes", async () => {
    confirmState.mounted = false;
    let asked = null;
    globalThis.window = { confirm: (text) => ((asked = text), true) };

    assert.equal(await confirmAction({ title: "Revoke this token?", description: "Integrations stop." }), true);
    assert.equal(asked, "Revoke this token?\n\nIntegrations stop.");
    delete globalThis.window;
});

test("with the dialog, the question opens it and the answer resolves the promise", async () => {
    confirmState.mounted = true;
    const answer = confirmAction({ title: "Leave Acme?", confirmLabel: "Leave", danger: true });

    assert.equal(confirmState.open, true);
    assert.equal(confirmState.confirmLabel, "Leave");
    assert.equal(confirmState.danger, true);
    answerConfirm(true);
    assert.equal(await answer, true);
    assert.equal(confirmState.open, false);
});

test("a second question answers no to the first, and closing the dialog answers no", async () => {
    confirmState.mounted = true;
    const first = confirmAction({ title: "First?" });
    const second = confirmAction({ title: "Second?" });

    assert.equal(await first, false);
    assert.equal(confirmState.title, "Second?");
    answerConfirm(false);
    assert.equal(await second, false);
    confirmState.mounted = false;
});
