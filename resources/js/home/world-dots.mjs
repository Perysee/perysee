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

import { centres, landDots } from "./world-dots.generated.mjs";

export { landDots };

const WIDTH = 1200;
const HEIGHT = 470;
const NORTH = 84;
const SOUTH = -58;

// Longitude and latitude on the 1200 x 470 grid of the map.
export const project = (lon, lat) => [((lon + 180) / 360) * WIDTH, ((NORTH - lat) / (NORTH - SOUTH)) * HEIGHT];

/**
 * One bubble per measured country, from 4 to 27 px of radius by the square root of its share (the busiest is 27),
 * the largest drawn first so that the small ones stay on top.
 * A code the map does not know is left out rather than guessed.
 */
export function bubbles(rows, total) {
    const peak = Math.max(1, ...rows.map((row) => row.count));
    return rows
        .filter((row) => centres[row.value])
        .map((row) => {
            const weight = Math.sqrt(row.count / peak);
            return {
                code: row.value,
                x: centres[row.value][0],
                y: centres[row.value][1],
                r: Math.round((4 + 23 * weight) * 10) / 10,
                share: total > 0 ? Math.round((row.count / total) * 100) : 0,
            };
        })
        .sort((a, b) => b.r - a.r);
}
