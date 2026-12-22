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

import { countryDots } from "../home/world-dots.generated.mjs";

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

/** Where a country sits on the 1200 x 470 grid: the centre of its squares' bounding box. */
export function anchorOf(code) {
    const dots = countryDots[code];
    if (!dots) return null;
    const points = [...dots.matchAll(/M(\d+) (\d+)h/g)].map((match) => [Number(match[1]), Number(match[2])]);
    const xs = points.map(([x]) => x);
    const ys = points.map(([, y]) => y);

    return { x: (Math.min(...xs) + Math.max(...xs) + 6) / 2, y: (Math.min(...ys) + Math.max(...ys) + 6) / 2 };
}
