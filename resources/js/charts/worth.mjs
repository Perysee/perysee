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
export const LAYERS = ["#8CBAE8", "#4791DA", "#0066CC", "#004993"];

/** The colour of each series of a card chart, in the order of its legend. */
export function worthColors(chart) {
    const count = chart?.series?.length ?? 0;
    if (chart?.type === "split") return chart.series.map((series) => ({ kept: "#0066CC", a: "#0066CC", b: "#4791DA", lost: "#3A465C" })[series.key] ?? "#4791DA");
    if (chart?.type === "steps") return ["#4791DA", "#5B6678"].slice(0, count);
    if (chart?.type === "stacked") return Array.from({ length: count }, (_, index) => LAYERS[Math.max(0, LAYERS.length - 1 - index)]);

    return Array(count).fill("#4791DA");
}

/** The legend of the card with the colour of every entry. */
export const worthLegend = (chart) => (chart?.legend ?? []).map((item, index) => ({ label: item.label, color: worthColors(chart)[index] ?? "#4791DA" }));
