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

// A screen that cannot load must never leave the workspace blank.
//
// Each screen is a separate file, fetched when it is first opened. After an update the old files are gone, so a tab
// opened before it fails to fetch them: the page reloads once to pick up the new ones. Any other failure, or the same
// one again, shows an error with a reload button instead of an empty page.

const KEY = "perysee:reloaded";
// After this delay, a new failure on the same page may reload again (another update, a flaky network).
const WINDOW_MS = 5 * 60 * 1000;
// A host that limits the rate of requests refuses a file, and would refuse it again if asked at once. A browser also
// keeps a failed import: only a new page asks again.
const RELOAD_DELAY_MS = 4000;

/** Whether an error means a file of the application could not be fetched. */
export function isChunkLoadError(error) {
    if (!error) {
        return false;
    }
    if (error.name === "ChunkLoadError") {
        return true;
    }

    return /dynamically imported module|Importing a module script failed|Unable to preload CSS/i.test(String(error.message ?? ""));
}

/**
 * Reloads the page unless it already did for this address a moment ago; says whether it reloads. A failure reported
 * again while the reload is under way (the loader of Vite, then the screen) waits for it too.
 */
export function reloadOnce(win = window, now = Date.now()) {
    if (win.__peryseeReloading) {
        return true;
    }
    try {
        const last = JSON.parse(win.sessionStorage.getItem(KEY) ?? "null");
        if (last && last.href === win.location.href && now - last.at < WINDOW_MS) {
            return false;
        }
        win.sessionStorage.setItem(KEY, JSON.stringify({ href: win.location.href, at: now }));
    } catch {
        // Without session storage there is no way to tell a second attempt from the first.
        return false;
    }
    win.__peryseeReloading = true;
    win.setTimeout(() => win.location.reload(), RELOAD_DELAY_MS);

    return true;
}

/**
 * How long to wait before asking again for a file that could not be fetched (a phone that lost the network for a
 * moment, a server that refused one request); null once it failed three times, or for any other error.
 */
export function retryDelay(error, attempts) {
    return isChunkLoadError(error) && attempts <= 2 ? [500, 1500][attempts - 1] : null;
}

const reported = new Set();

/**
 * Writes a screen that could not load or render to the log of the instance, once per error and screen: the browser
 * console of a phone is out of reach. Never throws.
 */
export async function reportScreenError(error, screen, address, win = window, post = (...args) => win.fetch(...args)) {
    const name = String(error?.name ?? "Error").slice(0, 100);
    const message = String(error?.message ?? error ?? "").slice(0, 500);
    const key = `${name}|${message}|${screen}`;
    if (!address || reported.has(key)) {
        return;
    }
    reported.add(key);
    try {
        const token = decodeURIComponent(win.document.cookie.split("; ").find((part) => part.startsWith("XSRF-TOKEN="))?.slice(11) ?? "");
        await post(address, {
            method: "POST",
            credentials: "same-origin",
            keepalive: true,
            headers: { Accept: "application/json", "Content-Type": "application/json", "X-XSRF-TOKEN": token },
            body: JSON.stringify({ name, message, screen: String(screen ?? "").slice(0, 100), url: String(win.location.href).slice(0, 500) }),
        });
    } catch {
        // The report is a help for the administrator; the screen already says what happened.
    }
}
