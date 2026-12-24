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

import { onBeforeUnmount, onMounted, ref } from "vue";

// The colours a chart draws with, read from the tokens of the page so that the light, the dark mode and a white
// label accent all reach the charts.
const NAMES = {
    blue: "--ui-primary",
    sky: "--brand-sky",
    navy: "--brand-navy",
    ink: "--ui-text",
    mut: "--ui-text-muted",
    dim: "--ui-text-dimmed",
    line: "--ui-border",
    panel: "--ui-bg-panel",
    soft: "--ui-bg-muted",
    tint: "--brand-bar",
    ghost: "--brand-ghost",
    up: "--brand-up",
    down: "--brand-down",
    m0: "--brand-map-0",
    m1: "--brand-map-1",
    m2: "--brand-map-2",
    m3: "--brand-map-3",
    m4: "--brand-map-4",
    m5: "--brand-map-5",
};
// Used when there is no document (tests, server rendering): the light theme of the design.
export const FALLBACK = { blue: "#0066CC", sky: "#4791DA", navy: "#002B56", ink: "#1D1D1F", mut: "#49494B", dim: "#68686C", line: "#ECECEF", panel: "#FFFFFF", soft: "#F6F6F8", tint: "#EAF2FC", ghost: "#C4C4C9", up: "#1A6E44", down: "#B42318", m0: "#E1E1E4", m1: "#BFD9F2", m2: "#8CBAE8", m3: "#4791DA", m4: "#0066CC", m5: "#002B56" };

export function readTheme(root = typeof document === "undefined" ? null : document.documentElement) {
    if (!root || typeof getComputedStyle === "undefined") return { ...FALLBACK };
    const style = getComputedStyle(root);

    return Object.fromEntries(Object.entries(NAMES).map(([key, name]) => [key, style.getPropertyValue(name).trim() || FALLBACK[key]]));
}

/** "#0066CC" at 22 % as rgba(); the build shortens it to "#06c". Anything that is not a hex colour is returned as it is. */
export function withAlpha(colour, alpha) {
    const match = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(colour);
    if (!match) return colour;
    const hex = match[1].length === 3 ? match[1].replace(/./g, "$&$&") : match[1];
    const [r, g, b] = [0, 2, 4].map((at) => parseInt(hex.slice(at, at + 2), 16));

    return `rgba(${r},${g},${b},${alpha})`;
}

/** The ramp stacked series climb through, the biggest first. */
export const ramp = (theme) => [theme.m5, theme.m4, theme.m3, theme.m2, theme.m1];

/** The theme as a ref that follows the colour mode. */
export function useChartTheme() {
    const theme = ref(readTheme());
    const refresh = () => (theme.value = readTheme());
    onMounted(() => {
        refresh();
        window.addEventListener("perysee:color-mode", refresh);
    });
    onBeforeUnmount(() => window.removeEventListener("perysee:color-mode", refresh));

    return theme;
}

export const prefersReducedMotion = () => typeof matchMedia !== "undefined" && matchMedia("(prefers-reduced-motion: reduce)").matches;
