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

import { niceScale } from "../home/chart.mjs";
import { stepPoints } from "./steps.mjs";
import { ramp, withAlpha } from "./theme.mjs";

const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

/** "2026-12-02" → "Dec 2"; anything else is a label already. */
export function dayLabel(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value));
    return match ? `${MONTHS[Number(match[2]) - 1]} ${Number(match[3])}` : String(value);
}

/** Which days carry a date under the axis: all of a week, a week apart for a month, six of them beyond. */
export function labelIndices(count) {
    if (count <= 8) return [...Array(count).keys()];
    if (count <= 35) {
        const indices = [];
        for (let index = 0; index < count; index += 7) indices.push(index);
        // The last day closes the axis unless it would sit on the date before it.
        if (count - 1 - indices[indices.length - 1] >= 4) indices.push(count - 1);
        else indices[indices.length - 1] = count - 1 === indices[indices.length - 1] ? indices[indices.length - 1] : count - 1;
        return indices;
    }
    return [0, 1, 2, 3, 4, 5].map((slot) => Math.round((slot * (count - 1)) / 5));
}

const lastKnown = (values) => values.length - 1 - [...values].reverse().findIndex((value) => value !== null && value !== undefined);

/**
 * The option of the step chart of a report: this period as a line over a soft area, the previous one in grey behind.
 * The days are the unit of the x axis (day i spans i to i + 1), so the steps are exact and never smoothed.
 */
export function stepOption({ values, previous = null, labels, theme, reduced = false, max = null }) {
    const days = values.length;
    const highest = Math.max(0, ...values.map((value) => value ?? 0), ...(previous ?? []).map((value) => value ?? 0));
    const scale = niceScale(max ?? highest);
    const text = { color: theme.dim, fontSize: 11, fontFamily: "'Rethink Sans', sans-serif" };
    const end = lastKnown(values);
    const area = { type: "linear", x: 0, y: 0, x2: 0, y2: 1, colorStops: [{ offset: 0, color: withAlpha(theme.blue, 0.22) }, { offset: 1, color: withAlpha(theme.blue, 0) }] };

    return {
        animation: !reduced,
        animationDuration: 300,
        aria: { enabled: true },
        grid: { left: 0, right: 48, top: 8, bottom: 30 },
        xAxis: {
            type: "value",
            min: 0,
            max: days,
            axisLine: { show: false },
            axisTick: { show: false },
            splitLine: { show: false },
            axisLabel: { ...text, margin: 14, customValues: labelIndices(days).map((index) => index + 0.5), formatter: (value) => labels[Math.min(days - 1, Math.floor(value))] },
        },
        yAxis: {
            type: "value",
            position: "right",
            min: 0,
            max: scale.max,
            interval: scale.ticks[1],
            axisLine: { show: false },
            axisTick: { show: false },
            axisLabel: { ...text, margin: 14, formatter: (value) => value.toLocaleString("en-US") },
            splitLine: { lineStyle: { color: theme.line, width: 1 } },
        },
        series: [
            ...(previous
                ? [{ id: "previous", type: "line", silent: true, symbol: "none", z: 2, data: stepPoints(previous), smooth: 0.35, smoothMonotone: "x", lineStyle: { width: 1.25, color: theme.ghost } }]
                : []),
            {
                id: "current",
                type: "line",
                silent: true,
                symbol: "none",
                z: 3,
                data: stepPoints(values),
                smooth: 0.35,
                smoothMonotone: "x",
                lineStyle: { width: 2.25, color: theme.blue, cap: "round", join: "round" },
                areaStyle: { color: area, origin: "start" },
                markPoint:
                    end >= 0
                        ? { silent: true, animation: false, symbol: "circle", symbolSize: 11, itemStyle: { color: theme.blue, borderColor: theme.panel, borderWidth: 2.5 }, label: { show: false }, data: [{ coord: [end + 1, values[end]] }] }
                        : undefined,
            },
        ],
        // For the Vue overlay (crosshair, tooltip): where a day sits.
        _scale: scale,
    };
}

/** Stacked days, one column per day with no gap, the biggest series at the foot. */
export function stackedOption({ series, labels, theme, reduced = false }) {
    const days = labels.length;
    const totals = labels.map((_, day) => series.reduce((sum, item) => sum + (item.values[day] ?? 0), 0));
    const scale = niceScale(Math.max(0, ...totals));
    const colours = ramp(theme);

    return {
        animation: !reduced,
        animationDuration: 300,
        aria: { enabled: true },
        grid: { left: 0, right: 0, top: 8, bottom: 0 },
        xAxis: { type: "category", data: labels, boundaryGap: true, show: false },
        yAxis: { type: "value", min: 0, max: scale.max, show: false },
        series: series.map((item, index) => ({
            id: item.key ?? String(index),
            name: item.label,
            type: "bar",
            stack: "total",
            silent: true,
            barWidth: "100%",
            barCategoryGap: 0,
            itemStyle: { color: item.color ?? colours[Math.min(index, colours.length - 1)] },
            data: item.values.map((value) => value ?? 0),
        })),
        _scale: scale,
        _days: days,
    };
}
