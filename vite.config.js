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
// A soft pill: a tint of the state, plain text, and a dot with a halo. No border. A badge with an icon keeps the
// icon instead of the dot, and a neutral one is a grey tag.
const badge = {
    slots: { base: "font-medium tracking-tight" },
    variants: {
        size: {
            xs: { base: "text-[11px]/4 h-[18px] px-2 py-0 gap-1.5 rounded-full" },
            sm: { base: "text-[11px]/4 h-5 px-2 py-0 gap-1.5 rounded-full" },
            md: { base: "text-xs/4 h-6 px-2.5 py-0 gap-1.5 rounded-full" },
        },
    },
    compoundVariants: [
        { variant: ["subtle", "soft", "outline"], class: "text-highlighted ring-0 before:mx-0.5 before:size-1.5 before:shrink-0 before:rounded-full before:ring-[3px] has-[[data-slot=leadingIcon]]:before:hidden" },
        { color: "primary", variant: ["subtle", "soft", "outline"], class: "bg-primary/10 before:bg-primary before:ring-primary/20" },
        { color: "secondary", variant: ["subtle", "soft", "outline"], class: "bg-secondary/10 before:bg-secondary before:ring-secondary/20" },
        { color: "success", variant: ["subtle", "soft", "outline"], class: "bg-success/10 before:bg-success before:ring-success/20" },
        { color: "info", variant: ["subtle", "soft", "outline"], class: "bg-info/10 before:bg-info before:ring-info/20" },
        { color: "warning", variant: ["subtle", "soft", "outline"], class: "bg-warning/10 before:bg-warning before:ring-warning/20" },
        { color: "error", variant: ["subtle", "soft", "outline"], class: "bg-error/10 before:bg-error before:ring-error/20" },
        { color: "neutral", variant: ["subtle", "soft", "outline"], class: "bg-accented/60 text-muted before:hidden" },
    ],
};
// A table never squeezes a column below its words: headings stay on one line, and a table wider than its place
// scrolls sideways instead of writing one column over the next.
const table = {
    ...theme.components.table,
    slots: { ...theme.components.table?.slots, th: "wrap-normal whitespace-nowrap", td: "wrap-break-word" },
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
                table,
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
