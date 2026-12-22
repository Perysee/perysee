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

import { countryDots, landDots } from "../home/world-dots.generated.mjs";

const land = [...landDots.matchAll(/M(\d+) (\d+)h/g)].map((match) => [Number(match[1]) + 3, Number(match[2]) + 3]);
const landUnder = (rect) => land.reduce((sum, [x, y]) => sum + (x >= rect.x && x <= rect.x + rect.w && y >= rect.y && y <= rect.y + rect.h ? 1 : 0), 0);

/**
 * The tint of each measured country, from 1 (the fewest views) to 5 (the most): the square root of the share of the
 * busiest country, cut in five equal steps, so that a small country still shows against a giant one.
 * A country with no view has no tint (level 0, the grey of the land).
 */
export function levels(rows) {
    const peak = Math.max(0, ...rows.map((row) => row.count));
    const result = {};
    for (const row of rows) {
        if (!(row.count > 0) || !(peak > 0)) continue;
        result[row.value] = Math.min(5, Math.max(1, Math.ceil(Math.sqrt(row.count / peak) * 5)));
    }

    return result;
}

/** One path per tint, so the whole map is six elements: the land, then levels 1 to 5. */
export function tintPaths(rows) {
    const level = levels(rows);
    const paths = ["", "", "", "", "", ""];
    for (const [code, dots] of Object.entries(countryDots)) paths[level[code] ?? 0] += dots;

    return paths;
}

const median = (values) => {
    const sorted = [...values].sort((x, y) => x - y);
    return sorted[Math.floor(sorted.length / 2)];
};

/** Where a country sits on the 1200 x 470 grid: the middle of its squares (the median, so an island far away does not pull it). */
export function anchorOf(code) {
    const dots = countryDots[code];
    if (!dots) return null;
    const points = [...dots.matchAll(/M(\d+) (\d+)h/g)].map((match) => [Number(match[1]), Number(match[2])]);

    return { x: median(points.map(([x]) => x)) + 3, y: median(points.map(([, y]) => y)) + 3 };
}

const overlaps = (a, b, gap = 6) => a.x < b.x + b.w + gap && b.x < a.x + a.w + gap && a.y < b.y + b.h + gap && b.y < a.y + a.h + gap;

/**
 * Where the callouts of the busiest countries go: close to their country but never over another callout, another
 * country's point or the edge of the map, with a leader line from the callout to the point.
 * `items` are `{ code, anchor: {x, y} }`, the busiest first (it chooses first).
 */
export function placeLabels(items, { width = 1200, height = 470, box = { w: 124, h: 52 } } = {}) {
    const placed = [];
    const points = items.map((item) => ({ x: item.anchor.x - 4, y: item.anchor.y - 4, w: 8, h: 8 }));
    const rings = [70, 110, 150, 200, 250];
    const angles = [-30, 30, 150, 210, -90, 90, -150, 0, 180, -60, 60, 120, 240];

    return items.map((item, index) => {
        // The candidates that fit; the one that hides the least land wins, the nearest on a tie.
        let chosen = null;
        let least = Infinity;
        for (const distance of rings) {
            for (const angle of angles) {
                const radians = (angle * Math.PI) / 180;
                const centre = { x: item.anchor.x + Math.cos(radians) * distance, y: item.anchor.y + Math.sin(radians) * distance * 0.7 };
                const rect = { x: Math.round(centre.x - box.w / 2), y: Math.round(centre.y - box.h / 2), ...box };
                const inside = rect.x >= 0 && rect.y >= 0 && rect.x + rect.w <= width && rect.y + rect.h <= height;
                if (!inside || placed.some((other) => overlaps(rect, other)) || points.some((point, at) => at !== index && overlaps(rect, point, 2)) || overlaps(rect, points[index], 10)) continue;
                const hidden = landUnder(rect);
                if (hidden < least) {
                    least = hidden;
                    chosen = rect;
                }
            }
        }
        chosen ??= { x: Math.min(width - box.w, Math.max(0, Math.round(item.anchor.x + 40))), y: Math.min(height - box.h, Math.max(0, Math.round(item.anchor.y + 40))), ...box };
        placed.push(chosen);
        // The leader line leaves the callout from the edge nearest to the point.
        const from = { x: Math.min(chosen.x + chosen.w, Math.max(chosen.x, item.anchor.x)), y: item.anchor.y < chosen.y ? chosen.y : item.anchor.y > chosen.y + chosen.h ? chosen.y + chosen.h : item.anchor.y };

        return { code: item.code, anchor: item.anchor, rect: chosen, line: from };
    });
}
