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

import { test, mock } from "node:test";
import assert from "node:assert/strict";
import { pollReport } from "../../resources/js/report-poll.mjs";

// The status of a funnel or journey calculation: asked after a delay that grows, paused while the tab is hidden,
// given up after repeated errors, and never asked again once the report is ready.
function fakeDocument(hidden = false) {
    const listeners = new Set();
    return {
        hidden,
        get visibilityState() { return this.hidden ? "hidden" : "visible"; },
        addEventListener: (_name, fn) => listeners.add(fn),
        removeEventListener: (_name, fn) => listeners.delete(fn),
        show() { this.hidden = false; listeners.forEach((fn) => fn()); },
        hide() { this.hidden = true; listeners.forEach((fn) => fn()); },
        listeners,
    };
}
const tick = async (ms) => { mock.timers.tick(ms); for (let i = 0; i < 5; i++) await Promise.resolve(); };

test("waits before the first request and backs off while the report is running", async () => {
    mock.timers.enable({ apis: ["setTimeout"] });
    const calls = [];
    const stop = pollReport({ fetchStatus: async () => { calls.push(Date.now()); return { status: "scanning" }; }, onStatus() {}, onError() {}, doc: fakeDocument() });
    await tick(4999); assert.equal(calls.length, 0, "the status in the page is fresh: no request at once");
    await tick(1); assert.equal(calls.length, 1);
    await tick(9999); assert.equal(calls.length, 1);
    await tick(1); assert.equal(calls.length, 2);
    await tick(20000); assert.equal(calls.length, 3);
    await tick(30000); assert.equal(calls.length, 4);
    await tick(30000); assert.equal(calls.length, 5, "the delay stops growing at 30 s");
    stop(); mock.timers.reset();
});

test("stops once the report is ready or failed", async () => {
    mock.timers.enable({ apis: ["setTimeout"] });
    let calls = 0; const seen = [];
    pollReport({ fetchStatus: async () => { calls++; return { status: "ready" }; }, onStatus: (s) => seen.push(s.status), onError() {}, doc: fakeDocument() });
    await tick(5000); await tick(60000);
    assert.equal(calls, 1); assert.deepEqual(seen, ["ready"]);
    mock.timers.reset();
});

test("pauses while the tab is hidden and resumes when it is shown", async () => {
    mock.timers.enable({ apis: ["setTimeout"] });
    const doc = fakeDocument(true); let calls = 0;
    const stop = pollReport({ fetchStatus: async () => { calls++; return { status: "scanning" }; }, onStatus() {}, onError() {}, doc });
    await tick(120000); assert.equal(calls, 0, "a hidden tab asks nothing");
    doc.show(); await tick(0); assert.equal(calls, 1, "showing the tab asks at once");
    stop(); assert.equal(doc.listeners.size, 0, "stopping removes the listener");
    mock.timers.reset();
});

test("gives up after ten errors in a row and says so", async () => {
    mock.timers.enable({ apis: ["setTimeout"] });
    let calls = 0; const errors = [];
    pollReport({ fetchStatus: async () => { calls++; throw new Error("down"); }, onStatus() {}, onError: (final) => errors.push(final), doc: fakeDocument() });
    for (let i = 0; i < 20; i++) await tick(30000);
    assert.equal(calls, 10);
    assert.equal(errors.at(-1), true, "the last error is final");
    assert.equal(errors.filter((e) => !e).length, 9);
    mock.timers.reset();
});
