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

import * as Vue from "vue";
import * as Inertia from "@inertiajs/vue3";
import { createModuleHost } from "./module-host.mjs";
import { confirmAction } from "./confirm.mjs";
import Pery from "./Components/ui/Pery.vue";

const prepared = new WeakMap();

/**
 * Registers the components modules use, fetched only on an instance that runs a module. To be awaited before the
 * first module script runs.
 */
export function prepareModuleComponents(app) {
    if (!prepared.has(app)) {
        prepared.set(app, import("./module-components.js").then(({ registerModuleComponents }) => registerModuleComponents(app)));
    }

    return prepared.get(app);
}

export const moduleHost = createModuleHost({
    document,
    globals: window,
    // Perysee.confirm({ title, description, confirmLabel, danger }) resolves to true or false (Core 0.20).
    // Perysee.Pery draws the cat of Perysee, or its default slot on a white-label instance.
    libraries: { Vue, Inertia, confirm: confirmAction, Pery },
});
