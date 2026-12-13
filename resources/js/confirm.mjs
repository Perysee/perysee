// One confirmation for the whole interface: a modal with the question, what it changes and a clearly named action.
// Pages and modules call confirmAction() and await the answer; until the dialog of the layout is mounted (a page
// rendered on the server, a test), the browser's own confirm answers instead.
import { reactive } from "vue";

export const confirmState = reactive({ open: false, title: "", description: "", confirmLabel: "Confirm", danger: false, resolve: null, mounted: false });

/**
 * @param {{ title: string, description?: string, confirmLabel?: string, danger?: boolean }} options
 * @returns {Promise<boolean>}
 */
export function confirmAction({ title, description = "", confirmLabel = "Confirm", danger = false }) {
    if (!confirmState.mounted) {
        return Promise.resolve(typeof window !== "undefined" && typeof window.confirm === "function" ? window.confirm(description ? `${title}\n\n${description}` : title) : false);
    }
    confirmState.resolve?.(false);

    return new Promise((resolve) => Object.assign(confirmState, { open: true, title, description, confirmLabel, danger, resolve }));
}

/** Closes the dialog with the answer; closing it any other way (Escape, outside click) answers no. */
export function answerConfirm(value) {
    const resolve = confirmState.resolve;
    Object.assign(confirmState, { open: false, resolve: null });
    resolve?.(value);
}
