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

const ACCENT_PATTERN = /^#[0-9a-fA-F]{6}$/;
const DEFAULT_NAME = "Perysee";

/** Shared with the Inertia title callback, which runs outside any component. */
export const brandState = { name: DEFAULT_NAME };

const WHITE = "#FFFFFF";
const BLACK = "#000000";
const INK = "#1D1D1F";
const LIGHT_BG = "#FBFBFD";

/**
 * The neutral steps of the dark theme. A brand tints them by a few percent, so each level keeps its distance from the
 * next one; the percentages grow with the level, from the workspace to the lines.
 */
const DARK_LEVELS = [
    ["--ui-bg-workspace", "#060709", 4],
    ["--ui-bg", "#0C0D10", 5],
    ["--brand-hero", "#0B0C0F", 5],
    ["--ui-bg-elevated", "#121418", 8],
    ["--ui-bg-panel", "#121418", 8],
    ["--ui-bg-muted", "#191B20", 10],
    ["--ui-bg-overlay", "#191B20", 10],
    ["--brand-subtle", "#191B20", 10],
    ["--ui-border-muted", "#1E2127", 11],
    ["--ui-bg-accented", "#23262C", 12],
    ["--ui-border", "#262A31", 14],
    ["--brand-line", "#31353D", 16],
    ["--ui-border-accented", "#6E7178", 10],
];

/** Neutral greys of the dark theme's secondary texts, used instead of the bluish ones of the Perysee theme. */
const DARK_TEXTS = [["--ui-text-dimmed", "#A0A0A4"], ["--ui-text-muted", "#BCBCC0"], ["--ui-text-toned", "#DADADD"]];

/** Steps of the brand palette: a share of the colour mixed with white up to 400, with black from 600. */
const PALETTE = [[50, WHITE, 6], [100, WHITE, 12], [200, WHITE, 25], [300, WHITE, 45], [400, WHITE, 72], [500, WHITE, 100], [600, BLACK, 86], [700, BLACK, 72], [800, BLACK, 56], [900, BLACK, 42], [950, BLACK, 28]];

function channels(hex) {
    return [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
}

/** `percent` % of `a` and the rest of `b`, in integer arithmetic so that BrandCss (PHP) gives the same bytes. */
function mix(a, b, percent) {
    const x = channels(a), y = channels(b);
    return "#" + x.map((v, i) => Math.floor((v * percent + y[i] * (100 - percent) + 50) / 100).toString(16).padStart(2, "0")).join("").toUpperCase();
}

function luminance(hex) {
    const linear = channels(hex).map((v) => v / 255).map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
    return linear[0] * 0.2126 + linear[1] * 0.7152 + linear[2] * 0.0722;
}

function contrast(a, b) {
    const x = luminance(a), y = luminance(b);
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
}

/** A colour so dark or so light that it cannot be read as text on one of the two themes. */
function isExtreme(hex) {
    const l = luminance(hex);
    return l < 0.02 || l > 0.6;
}

/**
 * The colour of solid buttons. A usable brand colour is kept as it is; one too light for a white label is darkened
 * towards the ink, only as far as the label needs to stay readable.
 */
function actionColour(accent, extreme) {
    let colour = accent;
    for (let percent = 95; extreme && contrast(WHITE, colour) < 4.5 && percent >= 0; percent -= 5) {
        colour = mix(accent, INK, percent);
    }
    return colour;
}

function block(selector, entries) {
    return `${selector}{${entries.map(([key, value]) => `${key}:${value};`).join("")}}`;
}

/**
 * CSS custom properties that recolor the interface with one accent: the brand palette in both modes, the primary and
 * action colours, and in dark mode the backgrounds and borders, tinted by a few percent. A colour too dark or too light
 * to be read keeps neutral texts and only tints the backgrounds. The value is validated again here, so nothing but a
 * six digit hex color can reach a stylesheet. app/Support/BrandCss.php renders the same bytes for the first paint
 * (tests/fixtures/accent-css.json holds both to it).
 */
export function accentCss(accent) {
    if (typeof accent !== "string" || !ACCENT_PATTERN.test(accent)) {
        return "";
    }
    const extreme = isExtreme(accent);
    const action = actionColour(accent, extreme);
    // A very light colour lifts the dark backgrounds quickly, so it tints them half as much.
    const dose = luminance(accent) > 0.6 ? (percent) => Math.floor(percent / 2) : (percent) => percent;
    const hover = mix(action, INK, 85);
    const palette = Object.fromEntries(PALETTE.map(([step, base, percent]) => [step, mix(accent, base, percent)]));
    const [r, g, b] = channels(palette[950]);

    const light = [
        ...PALETTE.map(([step]) => [`--color-brand-${step}`, palette[step]]),
        ["--ui-primary", extreme ? INK : accent],
        ["--brand-action", action],
        ["--brand-action-hover", hover],
        ["--brand-subtle", mix(accent, LIGHT_BG, 8)],
        ["--brand-band-deep", `rgb(${r} ${g} ${b} / 0.18)`],
        // The live card stays a night panel in both modes, tinted by the brand.
        ["--brand-night", mix(accent, "#0A0B0D", 14)],
        ["--brand-night-bar", palette[400]],
        ["--brand-night-text", palette[300]],
        // The charts, the map and the tinted bars of the reports follow the accent too.
        ["--brand-sky", palette[400]],
        ["--brand-navy", palette[900]],
        ["--brand-bar", mix(accent, WHITE, 9)],
        ["--brand-map-1", palette[200]],
        ["--brand-map-2", palette[300]],
        ["--brand-map-3", palette[400]],
        ["--brand-map-4", action],
        ["--brand-map-5", palette[900]],
        // The "Worth knowing" card is a night panel tinted by the brand.
        ["--brand-note", mix(accent, "#0A0B0D", 12)],
        ["--brand-note-line", mix(accent, "#0A0B0D", 22)],
        ["--brand-note-dim", mix(accent, "#A0A4AB", 18)],
    ];

    const surfaces = Object.fromEntries(DARK_LEVELS.map(([key, neutral, percent]) => [key, mix(accent, neutral, dose(percent))]));
    const primary = extreme ? "#F2F2F4" : mix(accent, WHITE, 55);
    const dark = [
        ["--ui-primary", primary],
        ["--ui-secondary", primary],
        ["--ui-info", primary],
        ["--brand-action", action],
        ["--brand-action-hover", hover],
        ...Object.entries(surfaces),
        ...DARK_TEXTS,
        ["--ui-text-inverted", surfaces["--ui-bg"]],
        ["--brand-art", palette[200]],
        ["--brand-warn-bg", mix("#E5B95C", surfaces["--ui-bg-elevated"], 9)],
        ["--brand-shadow-up", `0 0 0 1px ${surfaces["--ui-border"]}`],
        ["--brand-night", mix(accent, "#15171B", dose(16))],
        ["--brand-sky", mix(accent, WHITE, 72)],
        ["--brand-navy", mix(accent, WHITE, 22)],
        ["--brand-bar", mix(accent, surfaces["--ui-bg"], dose(22))],
        ["--brand-map-0", mix(accent, surfaces["--ui-bg-muted"], 8)],
        ["--brand-map-1", mix(accent, surfaces["--ui-bg-muted"], 25)],
        ["--brand-map-2", mix(accent, surfaces["--ui-bg-muted"], 40)],
        ["--brand-map-3", mix(accent, surfaces["--ui-bg-muted"], 62)],
        ["--brand-map-4", primary],
        ["--brand-map-5", mix(accent, WHITE, 22)],
        ["--brand-note", mix(accent, "#0A0B0D", dose(12))],
        ["--brand-note-line", mix(accent, "#0A0B0D", dose(22))],
        ["--brand-note-dim", mix(accent, "#A0A4AB", 18)],
        ["--brand-ghost", mix(accent, "#4B4F57", 14)],
        ["--brand-soft", surfaces["--ui-bg-muted"]],
        ["--brand-field", surfaces["--ui-bg-accented"]],
    ];

    return block(":root", light) + block(".dark", dark);
}

export function pageTitle(title, name = DEFAULT_NAME) {
    return title ? `${title} · ${name}` : name;
}

const IMAGE_PATTERN = /^(https:\/\/|\/)[^\s"'<>\\]+$/;

/** The icon of the tab: the brand favicon when it is a safe address, else the Perysee icon. */
export function faviconHref(branding, fallback) {
    const favicon = branding?.favicon;
    return typeof favicon === "string" && IMAGE_PATTERN.test(favicon) ? favicon : fallback;
}

/** Applies a brand to the document: the name of the titles, the accent colour and the tab icon. */
export function applyBrand(branding, defaultIcon) {
    brandState.name = branding?.name ?? DEFAULT_NAME;
    let style = document.getElementById("perysee-accent");
    if (!style) {
        style = document.createElement("style");
        style.id = "perysee-accent";
        document.head.appendChild(style);
    }
    style.textContent = accentCss(branding?.accent);
    const icon = document.querySelector("link[data-brand-icon]");
    if (icon && defaultIcon) {
        const href = faviconHref(branding, defaultIcon);
        if (icon.getAttribute("href") !== href) {
            icon.setAttribute("href", href);
            if (href === defaultIcon) icon.setAttribute("type", "image/svg+xml");
            else icon.removeAttribute("type");
        }
    }
}
