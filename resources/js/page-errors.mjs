// A screen that cannot load must never leave the workspace blank.
//
// Each screen is a separate file, fetched when it is first opened. After an update the old files are gone, so a tab
// opened before it fails to fetch them: the page reloads once to pick up the new ones. Any other failure, or the same
// one again, shows an error with a reload button instead of an empty page.

const KEY = "perysee:reloaded";
// After this delay, a new failure on the same page may reload again (another update, a flaky network).
const WINDOW_MS = 5 * 60 * 1000;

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

/** Reloads the page unless it already did for this address a moment ago; says whether it reloads. */
export function reloadOnce(win = window, now = Date.now()) {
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
    win.location.reload();

    return true;
}
