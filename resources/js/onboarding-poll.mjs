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

// The live test of the first-site guide: asks the instance every 5 seconds whether the first event arrived, for 2
// minutes of visible time at most. A hidden tab pauses the wait (no request, the 2 minutes stop running) and a
// visible one resumes it at once. The timer, the visibility and the request are given, so that the tests drive them.

export const POLL_INTERVAL_MS = 5000;
export const POLL_LIMIT_MS = 120000;

/**
 * @param {object} options
 * @param {() => Promise<object|null>} options.check asks the status; a null answer (refused, network) is skipped
 * @param {(status: object) => boolean} options.done whether a status ends the wait
 * @param {(status: object) => void} [options.onStatus] each status received
 * @param {(status: object) => void} [options.onDone] the status that ended the wait
 * @param {() => void} [options.onTimeout] the 2 minutes ran out
 * @param {{ setTimeout: Function, clearTimeout: Function, now: () => number }} [options.clock]
 * @param {{ hidden: boolean, addEventListener: Function, removeEventListener: Function }} [options.visibility]
 */
export function startPolling({ check, done, onStatus = () => {}, onDone = () => {}, onTimeout = () => {}, clock = globalThis, visibility = globalThis.document, interval = POLL_INTERVAL_MS, limit = POLL_LIMIT_MS }) {
    const now = () => (clock.now ? clock.now() : Date.now());
    let used = 0; // visible time spent waiting
    let since = null; // start of the current visible stretch
    let timer = null;
    let stopped = false;
    let inFlight = false;

    const elapsed = () => used + (since === null ? 0 : now() - since);
    const finish = () => {
        if (!stopped) used = elapsed();
        since = null;
        stopped = true;
        clock.clearTimeout(timer);
        timer = null;
        visibility?.removeEventListener?.("visibilitychange", onVisibility);
    };
    const schedule = (delay) => {
        clock.clearTimeout(timer);
        timer = clock.setTimeout(tick, delay);
    };
    async function tick() {
        timer = null;
        if (stopped || visibility?.hidden) return;
        if (elapsed() >= limit) {
            finish();
            onTimeout();
            return;
        }
        if (inFlight) return schedule(interval);
        inFlight = true;
        let status = null;
        try {
            status = await check();
        } catch {
            status = null;
        }
        inFlight = false;
        if (stopped) return;
        if (status) {
            onStatus(status);
            if (done(status)) {
                finish();
                onDone(status);
                return;
            }
        }
        if (!visibility?.hidden) schedule(interval);
    }
    function onVisibility() {
        if (stopped) return;
        if (visibility.hidden) {
            used = elapsed();
            since = null;
            clock.clearTimeout(timer);
            timer = null;
        } else {
            since = now();
            schedule(0);
        }
    }

    visibility?.addEventListener?.("visibilitychange", onVisibility);
    if (!visibility?.hidden) since = now();
    schedule(0);

    return {
        stop: finish,
        get stopped() {
            return stopped;
        },
        get elapsed() {
            return elapsed();
        },
    };
}
