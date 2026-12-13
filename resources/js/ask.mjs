import { shallowReactive } from "vue";

// Questions asked from a report (the "Ask" button of a tile) go to the one module that answers them, such as the
// assistant. The state is shared by the module host, which registers the module, and the buttons, which show only
// when a module active on the site answers.
export const askState = shallowReactive({ module: null, handler: null });

/** Sends a question with its context ({ site, card, from, to }) to the module; false when none answers. */
export function askFrom(question, context = {}) {
    if (typeof askState.handler !== "function") {
        return false;
    }
    askState.handler(question, context);

    return true;
}
