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

import { alignByRank, previousLabel } from "./comparison.mjs";
import { niceScale, tickEvery } from "./home/chart.mjs";
export const metricLabels = {
    pageviews: "Pageviews",
    sessions: "Sessions started",
    custom_events: "Custom events",
    conversions: "Goal conversions",
    hits: "Goal hits",
    views: "Views",
    errors: "Errors",
};
const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
// The axis shows "Nov 3" for a daily label; the tooltip keeps the full date of the data.
export function shortDate(label) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(label));
    return match ? `${MONTHS[Number(match[2]) - 1]} ${Number(match[3])}` : label;
}

export function lineOption(
    series,
    metric,
    {
        compact = false,
        reduced = false,
        primary = "#0066CC",
        area = primary,
        text = "#1D1D1F",
        border = "#1D1D1F24",
        background = "#FBFBFD",
        font = "'Rethink Sans', sans-serif",
        mono = "JetBrains Mono, monospace",
        dim = text,
        hair = border,
        comparison = null,
        markers = [],
        smooth = false,
    } = {},
) {
    // The same four round steps as the home chart, high enough for the previous period too.
    const highest = Math.max(0, ...series.map((point) => point[metric] ?? 0), ...(comparison ?? []).map((point) => point[metric] ?? 0));
    const scale = niceScale(highest);
    const label = { color: dim, fontFamily: mono, fontSize: 11 };
    const option = {
        animation: !reduced && !compact,
        animationDuration: 300,
        textStyle: { fontFamily: font, color: text },
        aria: { enabled: !compact },
        grid: {
            left: compact ? 0 : 56,
            right: compact ? 0 : 20,
            top: compact ? 4 : 12,
            bottom: compact ? 0 : 34,
        },
        tooltip: {
            show: !compact,
            trigger: "axis",
            renderMode: "richText",
            confine: true,
            backgroundColor: background,
            borderWidth: 0,
            borderRadius: 10,
            shadowBlur: 32,
            shadowOffsetY: 10,
            shadowColor: "rgba(29, 29, 31, 0.16)",
            padding: [10, 12],
            textStyle: { color: text, fontSize: 12 },
            axisPointer: {
                type: "line",
                lineStyle: { color: text, width: 1, type: "solid" },
            },
        },
        xAxis: {
            type: "category",
            data: series.map((point) => point.label),
            show: !compact,
            boundaryGap: false,
            axisLine: { show: false },
            axisTick: { show: false },
            axisLabel: {
                ...label,
                interval: tickEvery(series.length) - 1,
                hideOverlap: true,
                margin: 12,
                formatter: shortDate,
            },
        },
        yAxis: {
            type: "value",
            show: !compact,
            min: 0,
            max: scale.max,
            interval: scale.max / 4,
            minInterval: 1,
            axisLabel: { ...label, margin: 10 },
            splitLine: { lineStyle: { color: hair, width: 1, type: "solid" } },
        },
        series: [
            {
                name: metricLabels[metric],
                type: "line",
                data: series.map((point) => point[metric] ?? null),
                connectNulls: false,
                smooth,
                smoothMonotone: smooth ? "x" : undefined,
                showSymbol: series.length === 1,
                symbol: "circle",
                symbolSize: 8,
                lineStyle: { color: primary, width: compact ? 1.5 : 2, join: "round" },
                itemStyle: { color: primary },
                areaStyle: { color: area, opacity: 0.09 },
                emphasis: { itemStyle: { borderColor: background, borderWidth: 2 } },
            },
        ],
    };
    let markerSentence = "";
    if (markers.length) {
        // A vertical line and a short text, so a marker is never told by its colour alone: dotted for a break of the
        // measurement, dashed and dimmer for a note from a module.
        option.series[0].markLine = {
            silent: true,
            symbol: "none",
            animation: false,
            lineStyle: { color: text, width: 1.5, type: "dotted", opacity: 0.8 },
            data: markers.map((marker) => ({
                xAxis: marker.x,
                label: { show: true, formatter: marker.text, position: "insideEndTop", color: text, fontSize: 11 },
                ...(marker.kind === "note" ? { lineStyle: { color: dim, width: 1.5, type: "dashed", opacity: 0.7 } } : {}),
            })),
        };
        const breaks = markers.filter((marker) => marker.kind !== "note");
        const notes = markers.filter((marker) => marker.kind === "note");
        markerSentence = [
            breaks.length ? `Dotted vertical lines mark changes after which figures are not comparable: ${breaks.map((marker) => marker.description).join("; ")}.` : "",
            notes.length ? `Dashed vertical lines mark notes: ${notes.map((marker) => marker.description).join("; ")}.` : "",
        ].filter(Boolean).join(" ");
        option.aria.label = { description: `${metricLabels[metric]} over time. ${markerSentence}` };
    }
    if (!comparison) return option;
    // Align by the rank the server gives each previous point (day rank, or local hour slot); plain arrays fall back to their index.
    const byRank = alignByRank(comparison);
    const when = previousLabel;
    option.aria.label = {
        description: `${metricLabels[metric]} over time, with a dashed line for the previous period of the same length.${markerSentence && ` ${markerSentence}`}`,
    };
    option.legend = { show: false };
    option.tooltip.formatter = (points) => {
        const index = points[0].dataIndex;
        const previous = byRank.get(index);
        return [
            series[index]?.label,
            ...points.map(({ seriesName, value }, position) =>
                position === 0 || !previous
                    ? `${seriesName}: ${value ?? "—"}`
                    : `${seriesName} (${when(previous)}): ${value ?? "—"}`,
            ),
        ].join("\n");
    };
    option.series.push({
        name: "Previous period",
        type: "line",
        data: series.map((_, index) => byRank.get(index)?.[metric] ?? null),
        connectNulls: false,
        smooth: false,
        showSymbol: false,
        symbol: "circle",
        symbolSize: 6,
        lineStyle: { color: dim, width: 1, type: [4, 4] },
        itemStyle: { color: dim },
    });
    return option;
}
