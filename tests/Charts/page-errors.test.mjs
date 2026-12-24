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
import { isChunkLoadError, reloadOnce, retryDelay, reportScreenError } from "../../resources/js/page-errors.mjs";

// A page that cannot load must never stay blank: a missing file after an update reloads the page once, then the
// workspace shows an error with a reload button.
// A page of its own each time (a reload gives a new one), the session storage shared between them.
function fakeWindow(href = "https://perysee.test/sites/1/goals/2", stored = new Map()) {
    const win = {
        location: { href, reloaded: 0, reload() { this.reloaded += 1; } },
        waited: [],
        setTimeout(run, delay) { this.waited.push(delay); run(); },
        sessionStorage: { getItem: (k) => stored.get(k) ?? null, setItem: (k, v) => stored.set(k, String(v)) },
    };
    return win;
}

test("the errors of a file that disappeared after an update are recognised", () => {
    assert.ok(isChunkLoadError(new TypeError("Failed to fetch dynamically imported module: https://x.test/build/assets/GoalReport-abc.js")));
    assert.ok(isChunkLoadError(new TypeError("error loading dynamically imported module")));
    assert.ok(isChunkLoadError(new Error("Importing a module script failed.")));
    assert.ok(isChunkLoadError(Object.assign(new Error("x"), { name: "ChunkLoadError" })));
    assert.ok(!isChunkLoadError(new TypeError("Cannot read properties of null (reading 'type')")));
    assert.ok(!isChunkLoadError(undefined));
});

test("the page reloads once for an address, never in a loop", () => {
    const stored = new Map();
    const win = fakeWindow(undefined, stored);
    assert.equal(reloadOnce(win, 1000), true);
    assert.equal(win.location.reloaded, 1);
    const reloaded = fakeWindow(undefined, stored);
    assert.equal(reloadOnce(reloaded, 2000), false, "the second failure on the same page shows the error");
    assert.equal(reloaded.location.reloaded, 0);
    assert.equal(reloadOnce(fakeWindow(undefined, stored), 1000 + 5 * 60 * 1000), true, "a later update may reload again");
});

test("another page may reload on its own", () => {
    const win = fakeWindow();
    reloadOnce(win, 1000);
    win.location.href = "https://perysee.test/sites/1/pages";
    assert.equal(reloadOnce(win, 1500), true);
});

test("without session storage the page does not reload, to avoid a loop", () => {
    const win = fakeWindow();
    win.sessionStorage = { getItem() { throw new Error("blocked"); }, setItem() { throw new Error("blocked"); } };
    assert.equal(reloadOnce(win, 1000), false);
    assert.equal(win.location.reloaded, 0);
});

test("a failure reported twice before the reload ends waits for it, instead of showing the error", () => {
    // The loader of Vite and the screen both report a file that could not be fetched.
    const win = fakeWindow();
    assert.equal(reloadOnce(win, 1000), true);
    assert.equal(reloadOnce(win, 1001), true);
    assert.equal(win.location.reloaded, 1);
});

test("a file that could not be fetched is asked again twice, a little later each time, before anything else", () => {
    const missing = new TypeError("Failed to fetch dynamically imported module: https://x.test/build/assets/GoalsPage-abc.js");
    assert.equal(retryDelay(missing, 1), 500);
    assert.equal(retryDelay(missing, 2), 1500);
    assert.equal(retryDelay(missing, 3), null);
    assert.equal(retryDelay(new TypeError("Cannot read properties of null"), 1), null, "a bug of the screen is not asked again");
});

test("a screen that could not load is written to the logs of the instance, once per error", async () => {
    const sent = [];
    const win = { location: { href: "https://perysee.test/sites/1/goals" }, navigator: { userAgent: "UA" }, document: { cookie: "a=1; XSRF-TOKEN=tok%3D" } };
    const post = async (url, options) => { sent.push([url, options]); return { ok: true }; };
    const error = new Error("Importing a module script failed.");

    await reportScreenError(error, "sites.goals.index", "/client-errors", win, post);
    await reportScreenError(error, "sites.goals.index", "/client-errors", win, post);

    assert.equal(sent.length, 1);
    const [url, options] = sent[0];
    assert.equal(url, "/client-errors");
    assert.equal(options.headers["X-XSRF-TOKEN"], "tok=");
    assert.deepEqual(JSON.parse(options.body), { name: "Error", message: "Importing a module script failed.", screen: "sites.goals.index", url: "https://perysee.test/sites/1/goals" });
    await reportScreenError(error, "x", "/client-errors", win, async () => { throw new TypeError("offline"); }); // never throws
});

test("the reload waits, so that a host refusing a burst of requests has time to forget it", () => {
    let pending = null;
    const win = fakeWindow();
    win.setTimeout = (run, delay) => (pending = { run, delay });

    assert.equal(reloadOnce(win, 1000), true);
    assert.equal(win.location.reloaded, 0, "nothing is asked again at once");
    assert.ok(pending.delay >= 3000);
    pending.run();
    assert.equal(win.location.reloaded, 1);
});
