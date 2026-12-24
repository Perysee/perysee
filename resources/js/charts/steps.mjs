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

// A series is a smooth curve through the middle of each day, flat over the two half days at the edges. The curve is
// monotone (Fritsch-Carlson): it never dips below zero nor rises above a value that was not measured.
// A value that is null (a day the measure was not available) breaks the line instead of drawing a zero.

const fixed = (value) => (Math.round(value * 10) / 10).toFixed(1);
const known = (value) => value !== null && value !== undefined;

/** The points an ECharts line goes through, on a value axis where day i spans [i, i + 1]. */
export function stepPoints(values) {
    const points = [];
    values.forEach((value, index) => {
        if (!known(value)) {
            // A gap: ECharts leaves the line open at a null.
            points.push([index + 0.5, null]);
            return;
        }
        if (!known(values[index - 1])) points.push([index, value]);
        points.push([index + 0.5, value]);
        if (!known(values[index + 1])) points.push([index + 1, value]);
    });
    return points;
}

/** The runs of measured days, each as the points of its curve in the box. */
function runs(values, { x = 0, y = 0, width, height, max }) {
    const step = width / values.length;
    const top = (value) => y + height - (Math.min(value, max) / max) * height;
    const found = [];
    let run = null;
    values.forEach((value, index) => {
        if (!known(value)) {
            run = null;
            return;
        }
        if (!run) found.push((run = [[x + index * step, top(value)]]));
        run.push([x + (index + 0.5) * step, top(value)]);
        if (!known(values[index + 1])) run.push([x + (index + 1) * step, top(value)]);
    });
    return found;
}

/** The cubic segments through points whose x only grows (or only shrinks), without a move to the first one. */
function curve(points) {
    const n = points.length;
    const slopes = points.slice(1).map(([px, py], i) => (py - points[i][1]) / (px - points[i][0]));
    const tangents = points.map((_, i) => {
        if (i === 0) return slopes[0] ?? 0;
        if (i === n - 1) return slopes[n - 2];
        return slopes[i - 1] * slopes[i] <= 0 ? 0 : (slopes[i - 1] + slopes[i]) / 2;
    });
    slopes.forEach((slope, i) => {
        if (slope === 0) {
            tangents[i] = 0;
            tangents[i + 1] = 0;
            return;
        }
        const length = Math.hypot(tangents[i] / slope, tangents[i + 1] / slope);
        if (length > 3) {
            tangents[i] *= 3 / length;
            tangents[i + 1] *= 3 / length;
        }
    });
    return slopes
        .map((_, i) => {
            const [ax, ay] = points[i];
            const [bx, by] = points[i + 1];
            const third = (bx - ax) / 3;
            return `C${fixed(ax + third)} ${fixed(ay + tangents[i] * third)} ${fixed(bx - third)} ${fixed(by - tangents[i + 1] * third)} ${fixed(bx)} ${fixed(by)}`;
        })
        .join("");
}

const from = ([px, py]) => `M${fixed(px)} ${fixed(py)}`;

/** The curve of a series, drawn left to right in a box. */
export function stepPath(values, box) {
    if (values.length === 0 || !(box.max > 0)) return "";

    return runs(values, box)
        .map((run) => from(run[0]) + curve(run))
        .join("");
}

/** The same curve closed down to the baseline, for the soft area under it. */
export function stepArea(values, box) {
    if (values.length === 0 || !(box.max > 0)) return "";
    const base = fixed((box.y ?? 0) + box.height);

    return runs(values, box)
        .map((run) => `${from(run[0])}${curve(run)}V${base}H${fixed(run[0][0])}Z`)
        .join("");
}

/** Where the "here, now" dot sits: the right end of the last known day. */
export function endDot(values, { x = 0, y = 0, width, height, max }) {
    const last = values.length - 1 - [...values].reverse().findIndex(known);
    if (last < 0 || last > values.length - 1 || !(max > 0)) return null;
    const step = width / values.length;

    return { x: x + (last + 1) * step, y: y + height - (Math.min(values[last], max) / max) * height, index: last };
}

/** A running total, for the "ahead on N days" card. */
export function cumulative(values) {
    let sum = 0;
    return values.map((value) => (sum += value ?? 0));
}

/** Layers stacked: one closed path per layer, the first at the foot. */
export function stackedStepAreas(layers, box) {
    const days = layers[0]?.length ?? 0;
    if (days === 0 || !(box.max > 0)) return [];
    const sums = layers.map((_, level) => Array.from({ length: days }, (__, day) => layers.slice(0, level + 1).reduce((sum, layer) => sum + (layer[day] ?? 0), 0)));

    return layers.map((_, level) => {
        const upper = runs(sums[level], box)[0];
        const lower = runs(level === 0 ? Array(days).fill(0) : sums[level - 1], box)[0].reverse();

        return `${from(upper[0])}${curve(upper)}L${fixed(lower[0][0])} ${fixed(lower[0][1])}${curve(lower)}Z`;
    });
}

/** The tallest stack, for a shared scale. */
export const stackMax = (layers) => Math.max(0, ...Array.from({ length: layers[0]?.length ?? 0 }, (_, day) => layers.reduce((sum, layer) => sum + (layer[day] ?? 0), 0)));
