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

// The card of "Worth knowing" is dark in both themes, so its chart has colours of its own. The first layer is the darkest.
export const LAYERS = ["color-mix(in srgb, var(--brand-sky) 60%, white)", "var(--brand-sky)", "var(--brand-action)", "color-mix(in srgb, var(--brand-action) 75%, black)"];

/** The colour of each series of a card chart, in the order of its legend. */
export function worthColors(chart) {
    const count = chart?.series?.length ?? 0;
    if (chart?.type === "split") return chart.series.map((series) => ({ kept: "var(--brand-action)", a: "var(--brand-action)", b: "var(--brand-sky)", lost: "#3A465C" })[series.key] ?? "var(--brand-sky)");
    if (chart?.type === "steps") return ["var(--brand-sky)", "#5B6678"].slice(0, count);
    if (chart?.type === "stacked") return Array.from({ length: count }, (_, index) => LAYERS[Math.max(0, LAYERS.length - 1 - index)]);

    return Array(count).fill("var(--brand-sky)");
}

/** The legend of the card with the colour of every entry. */
export const worthLegend = (chart) => (chart?.legend ?? []).map((item, index) => ({ label: item.label, color: worthColors(chart)[index] ?? "var(--brand-sky)" }));
