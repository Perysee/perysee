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
import { POLL_INTERVAL_MS, POLL_LIMIT_MS, startPolling } from "../../resources/js/onboarding-poll.mjs";

// The live test of the first-site guide: one request every 5 seconds, a stop after 2 minutes of visible waiting,
// nothing while the tab is hidden.

function fakeClock() {
    let time = 0;
    let next = 1;
    const timers = new Map();
    return {
        now: () => time,
        setTimeout(fn, delay) {
            const id = next++;
            timers.set(id, { at: time + delay, fn });
            return id;
        },
        clearTimeout(id) {
            timers.delete(id);
        },
        // Runs the timers due within `ms`, in order, letting the awaited checks settle between them.
        async advance(ms) {
            const end = time + ms;
            for (;;) {
                const due = [...timers.entries()].filter(([, t]) => t.at <= end).sort((a, b) => a[1].at - b[1].at)[0];
                if (!due) break;
                timers.delete(due[0]);
                time = due[1].at;
                await due[1].fn();
                await new Promise((resolve) => setImmediate(resolve));
            }
            time = end;
        },
        pending: () => timers.size,
    };
}

function fakeVisibility() {
    const listeners = new Set();
    return {
        hidden: false,
        addEventListener: (_, fn) => listeners.add(fn),
        removeEventListener: (_, fn) => listeners.delete(fn),
        set(hidden) {
            this.hidden = hidden;
            listeners.forEach((fn) => fn());
        },
        listeners,
    };
}

test("it asks every 5 seconds and stops after 2 minutes without an event", async () => {
    const clock = fakeClock();
    const visibility = fakeVisibility();
    let calls = 0;
    let timedOut = false;
    const poll = startPolling({ check: async () => (calls++, { state: "waiting" }), done: (s) => s.state === "receiving", onTimeout: () => (timedOut = true), clock, visibility });

    await clock.advance(POLL_INTERVAL_MS * 3);
    assert.equal(calls, 4, "at 0, 5, 10 and 15 seconds");
    await clock.advance(POLL_LIMIT_MS);
    assert.equal(timedOut, true);
    assert.equal(calls, POLL_LIMIT_MS / POLL_INTERVAL_MS, "24 requests in 2 minutes, none after");
    assert.equal(poll.stopped, true);
    assert.equal(clock.pending(), 0);
    assert.equal(visibility.listeners.size, 0, "the page listener is removed");
});

test("it stops at the first event and hands it over", async () => {
    const clock = fakeClock();
    const answers = [{ state: "waiting" }, { state: "waiting" }, { state: "receiving", last_event: { path: "/" } }];
    let received = null;
    startPolling({ check: async () => answers.shift() ?? { state: "receiving" }, done: (s) => s.state === "receiving", onDone: (s) => (received = s), clock, visibility: fakeVisibility() });

    await clock.advance(60000);
    assert.deepEqual(received, { state: "receiving", last_event: { path: "/" } });
    assert.equal(clock.pending(), 0);
});

test("a hidden tab sends nothing and does not use up the 2 minutes", async () => {
    const clock = fakeClock();
    const visibility = fakeVisibility();
    let calls = 0;
    let timedOut = false;
    const poll = startPolling({ check: async () => (calls++, { state: "waiting" }), done: () => false, onTimeout: () => (timedOut = true), clock, visibility });

    await clock.advance(60000); // one visible minute: 0..60 s
    const before = calls;
    visibility.set(true);
    await clock.advance(10 * 60000);
    assert.equal(calls, before, "nothing while hidden");
    assert.equal(timedOut, false);

    visibility.set(false);
    await clock.advance(1);
    assert.equal(calls, before + 1, "it asks again as soon as the tab is visible");
    await clock.advance(POLL_LIMIT_MS);
    assert.equal(timedOut, true);
    assert.ok(Math.abs(poll.elapsed - POLL_LIMIT_MS) <= POLL_INTERVAL_MS, "the limit counts visible time only");
});

test("a refused or failed request is skipped, the wait goes on", async () => {
    const clock = fakeClock();
    let calls = 0;
    let received = null;
    startPolling({
        check: async () => {
            calls++;
            if (calls === 1) return null;
            if (calls === 2) throw new Error("offline");
            return { state: "receiving" };
        },
        done: (s) => s.state === "receiving",
        onDone: (s) => (received = s),
        clock,
        visibility: fakeVisibility(),
    });

    await clock.advance(20000);
    assert.equal(calls, 3);
    assert.deepEqual(received, { state: "receiving" });
});
