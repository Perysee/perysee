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

import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";
import vue from "@vitejs/plugin-vue";
import ui from "@nuxt/ui/vite";
import theme from "./resources/js/brand-theme.json" with { type: "json" };
// A quiet pill: hairline edge, plain text, and the state as a dot. A badge with an icon keeps the icon instead.
const badge = {
    slots: { base: "font-medium" },
    variants: {
        size: {
            xs: { base: "text-[11px]/4 px-2 py-0 gap-1.5 rounded-full" },
            sm: { base: "text-[11px]/4 px-2 py-0.5 gap-1.5 rounded-full" },
            md: { base: "text-xs/4 px-2.5 py-0.5 gap-1.5 rounded-full" },
        },
    },
    compoundVariants: [
        { variant: ["subtle", "soft", "outline"], class: "bg-default text-default ring ring-inset ring-default before:size-1.5 before:shrink-0 before:rounded-full has-[[data-slot=leadingIcon]]:before:hidden" },
        { color: "primary", variant: ["subtle", "soft", "outline"], class: "before:bg-primary" },
        { color: "secondary", variant: ["subtle", "soft", "outline"], class: "before:bg-secondary" },
        { color: "success", variant: ["subtle", "soft", "outline"], class: "before:bg-success" },
        { color: "info", variant: ["subtle", "soft", "outline"], class: "before:bg-info" },
        { color: "warning", variant: ["subtle", "soft", "outline"], class: "before:bg-warning" },
        { color: "error", variant: ["subtle", "soft", "outline"], class: "before:bg-error" },
        { color: "neutral", variant: ["subtle", "soft", "outline"], class: "before:bg-inverted/30" },
    ],
};
export default defineConfig({
    plugins: [
        laravel({
            input: [
                "resources/css/app.css",
                "resources/js/app.js",
                "resources/css/legacy.css",
            ],
            refresh: true,
        }),
        vue(),
        ui({
            router: "inertia",
            colorMode: false,
            dts: false,
            ui: {
                colors: theme.colors,
                ...theme.components,
                badge,
                card: {
                    ...theme.components.card,
                    defaultVariants: {
                        variant: theme.style.defaults.variants.panels,
                    },
                },
                icons: {
                    menu: "i-tabler-menu-2",
                    close: "i-tabler-x",
                    chevronDown: "i-tabler-chevron-down",
                    chevronUp: "i-tabler-chevron-up",
                    chevronLeft: "i-tabler-chevron-left",
                    chevronRight: "i-tabler-chevron-right",
                    chevronDoubleLeft: "i-tabler-chevrons-left",
                    chevronDoubleRight: "i-tabler-chevrons-right",
                    search: "i-tabler-search",
                    loading: "i-tabler-loader-2",
                    check: "i-tabler-check",
                    minus: "i-tabler-minus",
                    plus: "i-tabler-plus",
                    error: "i-tabler-alert-circle",
                    warning: "i-tabler-alert-triangle",
                    info: "i-tabler-info-circle",
                    success: "i-tabler-circle-check",
                    external: "i-tabler-external-link",
                    ellipsis: "i-tabler-dots",
                },
            },
            icon: { clientBundle: { scan: true } },
        }),
    ],
    server: { watch: { ignored: ["**/storage/framework/views/**"] } },
});
