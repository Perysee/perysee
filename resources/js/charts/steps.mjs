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

// The signature of the interface: a series climbs by steps, one step per day, centred on its day, never smoothed.
// A value that is null (a day the measure was not available) breaks the line instead of drawing a zero.

const fixed = (value) => (Math.round(value * 10) / 10).toFixed(1);

/** The coordinates of a staircase on a value axis: day i spans [i, i + 1] at its own height. */
export function stepPoints(values) {
    const points = [];
    values.forEach((value, index) => {
        if (value === null || value === undefined) {
            // A gap: ECharts leaves the line open at a null.
            points.push([index, null], [index + 1, null]);
            return;
        }
        points.push([index, value], [index + 1, value]);
    });
    return points;
}

/** The step path of a series, drawn left to right in a box; each day is a step of the same width. */
export function stepPath(values, { x = 0, y = 0, width, height, max }) {
    const days = values.length;
    if (days === 0 || !(max > 0)) return "";
    const step = width / days;
    const top = (value) => fixed(y + height - (Math.min(value, max) / max) * height);
    let path = "";
    let previous = null;
    values.forEach((value, index) => {
        const left = x + index * step;
        const right = left + step;
        if (value === null || value === undefined) {
            previous = null;
            return;
        }
        path += previous === null ? `M${fixed(left)} ${top(value)}` : `V${top(value)}`;
        path += `H${fixed(right)}`;
        previous = value;
    });
    return path;
}

/** The same staircase closed down to the baseline, for the soft area under it. */
export function stepArea(values, box) {
    const line = stepPath(values, box);
    if (!line) return "";
    const last = values.length - 1 - [...values].reverse().findIndex((value) => value !== null && value !== undefined);
    const first = values.findIndex((value) => value !== null && value !== undefined);
    const step = box.width / values.length;
    const base = fixed(box.y + box.height);
    const startX = fixed(box.x + first * step);
    const endX = fixed(box.x + (last + 1) * step);

    void endX;

    return `${line}V${base}H${startX}Z`;
}

/** Where the "here, now" dot sits: the right end of the last known step. */
export function endDot(values, { x = 0, y = 0, width, height, max }) {
    const last = values.length - 1 - [...values].reverse().findIndex((value) => value !== null && value !== undefined);
    if (last < 0 || last > values.length - 1 || !(max > 0)) return null;
    const step = width / values.length;

    return { x: x + (last + 1) * step, y: y + height - (Math.min(values[last], max) / max) * height, index: last };
}

/** A running total, for the "ahead on N days" card. */
export function cumulative(values) {
    let sum = 0;
    return values.map((value) => (sum += value ?? 0));
}

/** Layers stacked step by step: one closed path per layer, the first at the foot. */
export function stackedStepAreas(layers, { x = 0, y = 0, width, height, max }) {
    const days = layers[0]?.length ?? 0;
    if (days === 0 || !(max > 0)) return [];
    const step = width / days;
    const at = (value) => fixed(y + height - (Math.min(value, max) / max) * height);
    const sums = layers.map((_, level) => Array.from({ length: days }, (__, day) => layers.slice(0, level + 1).reduce((sum, layer) => sum + (layer[day] ?? 0), 0)));

    return layers.map((_, level) => {
        const upper = sums[level];
        const lower = level === 0 ? Array(days).fill(0) : sums[level - 1];
        let path = `M${fixed(x)} ${at(upper[0])}`;
        upper.forEach((value, day) => {
            path += `${day === 0 ? "" : `V${at(value)}`}H${fixed(x + (day + 1) * step)}`;
        });
        path += `V${at(lower[days - 1])}`;
        for (let day = days - 1; day >= 0; day -= 1) path += `H${fixed(x + day * step)}${day === 0 ? "" : `V${at(lower[day - 1])}`}`;

        return `${path}Z`;
    });
}

/** The tallest stack, for a shared scale. */
export const stackMax = (layers) => Math.max(0, ...Array.from({ length: layers[0]?.length ?? 0 }, (_, day) => layers.reduce((sum, layer) => sum + (layer[day] ?? 0), 0)));
