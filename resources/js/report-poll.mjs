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

// Polls the status of a funnel or journey calculation. The page already holds a fresh status, so the first request
// waits; the delay then grows (5, 10, 20, 30 s), nothing is asked while the tab is hidden, and ten errors in a row
// stop the polling. Returns a function that stops it.
const DELAYS = [5000, 10000, 20000, 30000];
const MAX_ERRORS = 10;

export function pollReport({ fetchStatus, onStatus, onError, doc = globalThis.document }) {
    let timer = null;
    let attempt = 0;
    let errors = 0;
    let stopped = false;
    let due = false;

    const schedule = () => {
        clearTimeout(timer);
        timer = setTimeout(run, DELAYS[Math.min(attempt, DELAYS.length - 1)]);
    };
    const run = async () => {
        if (stopped) return;
        if (doc?.visibilityState === "hidden") {
            due = true;
            return;
        }
        due = false;
        attempt++;
        try {
            const status = await fetchStatus();
            if (stopped) return;
            errors = 0;
            onStatus(status);
            if (["ready", "error"].includes(status?.status)) return stop();
        } catch (error) {
            if (stopped || error?.name === "AbortError") return;
            errors++;
            const final = errors >= MAX_ERRORS;
            onError(final);
            if (final) return stop();
        }
        schedule();
    };
    const onVisibility = () => {
        if (!stopped && due && doc.visibilityState === "visible") run();
    };
    const stop = () => {
        stopped = true;
        clearTimeout(timer);
        doc?.removeEventListener?.("visibilitychange", onVisibility);
    };

    doc?.addEventListener?.("visibilitychange", onVisibility);
    schedule();

    return stop;
}
