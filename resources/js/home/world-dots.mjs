import { centres, landDots } from "./world-dots.generated.mjs";

export { landDots };

const WIDTH = 1200;
const HEIGHT = 470;
const NORTH = 84;
const SOUTH = -58;

// Longitude and latitude on the 1200 x 470 grid of the map.
export const project = (lon, lat) => [((lon + 180) / 360) * WIDTH, ((NORTH - lat) / (NORTH - SOUTH)) * HEIGHT];

/**
 * One bubble per measured country, from 8 to 27 px of radius by its share of the pageviews, biggest first.
 * A code the map does not know is left out rather than guessed.
 */
export function bubbles(rows, total) {
    const peak = Math.max(1, ...rows.map((row) => row.count));
    return rows
        .filter((row) => centres[row.value])
        .map((row) => ({
            code: row.value,
            x: centres[row.value][0],
            y: centres[row.value][1],
            r: Math.round((7 + (20 * Math.sqrt(row.count / peak))) * 10) / 10,
            share: total > 0 ? Math.round((row.count / total) * 100) : 0,
        }));
}
