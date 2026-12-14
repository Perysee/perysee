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

import { createApp, h } from "vue";
import { createInertiaApp } from "@inertiajs/vue3";
import ui from "@nuxt/ui/vue-plugin";
import { brandState, pageTitle } from "./branding.mjs";
import { registerModuleComponents } from "./module-components.js";
import { reloadOnce } from "./page-errors.mjs";
// A file of the application that disappeared after an update: reload once to fetch the new ones.
window.addEventListener("vite:preloadError", (event) => {
    if (reloadOnce()) {
        event.preventDefault();
    }
});
createInertiaApp({
    title: (title) => pageTitle(title, brandState.name),
    // Public share pages are standalone; every other screen goes through the workspace shell.
    resolve: (name) =>
        name.startsWith("Share/")
            ? import.meta.glob("./Pages/Share/*.vue")[`./Pages/${name}.vue`]()
            : import("./Pages/Workspace.vue"),
    setup({ el, App, props, plugin }) {
        brandState.name = props.initialPage?.props?.branding?.name ?? brandState.name;
        const app = createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ui);
        registerModuleComponents(app);
        app.mount(el);
    },
    progress: { color: "#0066CC", showSpinner: false },
});
