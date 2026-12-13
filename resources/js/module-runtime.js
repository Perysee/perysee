import * as Vue from "vue";
import * as Inertia from "@inertiajs/vue3";
import { createModuleHost } from "./module-host.mjs";
import { confirmAction } from "./confirm.mjs";

export const moduleHost = createModuleHost({
    document,
    globals: window,
    // Perysee.confirm({ title, description, confirmLabel, danger }) resolves to true or false (Core 0.20).
    libraries: { Vue, Inertia, confirm: confirmAction },
});
