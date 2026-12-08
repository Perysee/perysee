import { test } from "node:test";
import assert from "node:assert/strict";
import { isChunkLoadError, reloadOnce } from "../../resources/js/page-errors.mjs";

// A page that cannot load must never stay blank: a missing file after an update reloads the page once, then the
// workspace shows an error with a reload button.
function fakeWindow(href = "https://perysee.test/sites/1/goals/2") {
    const stored = new Map();
    const win = {
        location: { href, reloaded: 0, reload() { this.reloaded += 1; } },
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
    const win = fakeWindow();
    assert.equal(reloadOnce(win, 1000), true);
    assert.equal(win.location.reloaded, 1);
    assert.equal(reloadOnce(win, 2000), false, "the second failure on the same page shows the error");
    assert.equal(win.location.reloaded, 1);
    assert.equal(reloadOnce(win, 1000 + 5 * 60 * 1000), true, "a later update may reload again");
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
