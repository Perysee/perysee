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

// Geometry of the Home charts: plain SVG paths, so they match the mockup exactly and stay light.
import { shortDate } from "../chart-options.mjs";

const point = (values, index, width, height, max) => {
    const x = values.length === 1 ? width / 2 : (index / (values.length - 1)) * width;
    return `${x.toFixed(1)} ${(height - (values[index] / max) * height).toFixed(1)}`;
};

export function linePath(values, width, height, max) {
    let path = "";
    let drawing = false;
    values.forEach((value, index) => {
        if (value === null || value === undefined) {
            drawing = false;
            return;
        }
        path += `${drawing ? "L" : "M"}${point(values, index, width, height, max)}`;
        drawing = true;
    });
    return values.length === 1 && path ? `${path}h0.1` : path;
}

export function areaPath(values, width, height, max) {
    const known = values.map((value) => value ?? 0);
    if (known.length < 2) return "";
    const points = known.map((_, index) => point(known, index, width, height, max));
    return `M0.0 ${height.toFixed(1)}L${points.join("L")}L${width.toFixed(1)} ${height.toFixed(1)}Z`;
}

export function niceScale(highest) {
    const top = Math.max(highest, 4);
    const magnitude = 10 ** Math.floor(Math.log10(top / 4));
    const step = [1, 1.25, 1.5, 2, 2.5, 3, 4, 5, 7.5, 10]
        .map((multiple) => multiple * magnitude)
        // Counts are whole numbers: a step such as 1.25 would label the axis with fractions.
        .find((candidate) => Number.isInteger(candidate) && candidate * 4 >= top);
    return { max: step * 4, ticks: [0, 1, 2, 3, 4].map((index) => step * index) };
}

// How many points share one date label.
export const tickEvery = (count) => (count <= 7 ? 1 : count <= 24 ? 3 : Math.ceil(count / 8));

export function xTicks(labels) {
    const every = tickEvery(labels.length);
    return labels.flatMap((label, index) =>
        index % every
            ? []
            : [{
                  at: labels.length === 1 ? 0.5 : index / (labels.length - 1),
                  label: /^\d{2}:\d{2}/.test(label) ? label.slice(0, 5) : shortDate(label),
              }],
    );
}

const coordinates = (values, width, height, max) =>
    values.map((value, index) =>
        value === null || value === undefined
            ? null
            : [values.length === 1 ? width / 2 : (index / (values.length - 1)) * width, height - (value / max) * height],
    );

// Control points of a monotone cubic through the points (Fritsch-Carlson): a smooth curve that never overshoots a
// peak or dips under the baseline.
function curve(run) {
    const count = run.length;
    const slopes = run.slice(1).map(([x, y], index) => (y - run[index][1]) / (x - run[index][0]));
    const tangents = run.map((_, index) => {
        if (index === 0) return slopes[0];
        if (index === count - 1) return slopes[count - 2];
        return slopes[index - 1] * slopes[index] <= 0 ? 0 : (slopes[index - 1] + slopes[index]) / 2;
    });
    slopes.forEach((slope, index) => {
        if (slope === 0) {
            tangents[index] = 0;
            tangents[index + 1] = 0;
            return;
        }
        const a = tangents[index] / slope;
        const b = tangents[index + 1] / slope;
        const size = Math.hypot(a, b);
        if (size > 3) {
            tangents[index] = (3 * a * slope) / size;
            tangents[index + 1] = (3 * b * slope) / size;
        }
    });
    return run.slice(1).map(([x, y], index) => {
        const [x0, y0] = run[index];
        const third = (x - x0) / 3;
        return `C${(x0 + third).toFixed(1)} ${(y0 + tangents[index] * third).toFixed(1)} ${(x - third).toFixed(1)} ${(y - tangents[index + 1] * third).toFixed(1)} ${x.toFixed(1)} ${y.toFixed(1)}`;
    });
}

// The line of the Home charts as drawn in the mockup: smooth, broken at a missing value.
export function smoothLine(values, width, height, max) {
    if (values.length === 1) return linePath(values, width, height, max);
    let path = "";
    let run = [];
    const flush = () => {
        if (run.length === 1) path += `M${run[0][0].toFixed(1)} ${run[0][1].toFixed(1)}h0.1`;
        if (run.length > 1) path += `M${run[0][0].toFixed(1)} ${run[0][1].toFixed(1)}${curve(run).join("")}`;
        run = [];
    };
    for (const spot of coordinates(values, width, height, max)) {
        if (spot === null) flush();
        else run.push(spot);
    }
    flush();
    return path;
}

// The same curve closed on the baseline, for the soft fill under it.
export function smoothArea(values, width, height, max) {
    const known = values.map((value) => value ?? 0);
    if (known.length < 2) return "";
    const spots = coordinates(known, width, height, max);
    return `M0.0 ${height.toFixed(1)}L${spots[0][0].toFixed(1)} ${spots[0][1].toFixed(1)}${curve(spots).join("")}L${width.toFixed(1)} ${height.toFixed(1)}Z`;
}

// Where each note marker ({x, text, description}, from moduleChartMarkers) stands on the home chart: the share of the
// width of its day. A lone point sits in the middle, like the line itself.
export function notePlaces(series, notes) {
    const index = new Map(series.map((point, at) => [point.date, at]));
    return (notes ?? []).flatMap((note) => {
        const at = index.get(note.x);
        if (at === undefined) return [];
        const share = series.length === 1 ? 0.5 : at / (series.length - 1);
        return [{ index: at, left: `${(share * 100).toFixed(2)}%`, text: note.text, description: note.description }];
    });
}
