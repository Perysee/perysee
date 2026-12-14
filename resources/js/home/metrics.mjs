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

import { describeComparison, describeVariation, reasonTexts, variation } from "../comparison.mjs";

const number = new Intl.NumberFormat("en");
export const figure = (value) => (value === null || value === undefined ? "—" : number.format(value));

// A site that was never measured, as opposed to one that is quiet in this period. Demonstration sites carry synthetic data.
export const isWaiting = (site) => !site.first_collected_at && !site.is_demo;

const plural = (count, unit) => `${count} ${unit}${count === 1 ? "" : "s"}`;

// How long ago, in the words of a card: "14 min", "5 hours", "6 days".
function since(from, now) {
    const minutes = Math.max(0, Math.floor((Date.parse(now) - Date.parse(from)) / 60000));
    if (minutes < 60) return `${minutes} min`;
    if (minutes < 2880) return plural(Math.floor(minutes / 60), "hour");
    return plural(Math.floor(minutes / 1440), "day");
}

// The state of a site on its card: figures being rebuilt, never heard, quiet for days, or when it was last heard.
export function siteStatus(site, summary, now) {
    if (summary.freshness.pending) return { label: "Pending · figures being rebuilt", tone: "pending" };
    if (isWaiting(site)) return { label: "Waiting", tone: "waiting" };
    if (!site.last_event_at) return { label: site.is_demo ? "Demonstration data" : "No recent event", tone: site.is_demo ? "live" : "quiet" };
    const ago = since(site.last_event_at, now);
    if (site.silent) return { label: `Silent · ${ago}`, tone: "silent" };
    return Date.parse(now) - Date.parse(site.last_event_at) < 3600000 ? { label: `Live · ${ago} ago`, tone: "live" } : { label: `Active · ${ago} ago`, tone: "live" };
}

// Home shows the change of a period that includes today, as designed, and says on hover that the day is not over.
// Every other reason for withholding a percentage stands.
function homeVariation(current, previous, reliability) {
    const described = describeComparison(current, previous, reliability);
    if (reliability?.reason !== "current_period") return described;
    const change = variation(current, previous);
    if (!change) return described;
    const { text, label } = describeVariation(change);
    return { ...described, percent: text, label, direction: change.direction, reasonText: null, note: reasonTexts.current_period };
}

export function siteMetrics(summary, comparison) {
    return [
        ["pageviews", "Pageviews"],
        ["sessions", "Sessions"],
        ["custom_events", "Custom events"],
    ].map(([key, label]) => ({
        key,
        label,
        value: figure(summary.totals[key]),
        variation: comparison
            ? homeVariation(summary.totals[key], comparison.totals?.[key] ?? null, comparison.reliability?.[key])
            : null,
        unavailable: key === "sessions" && summary.availability.sessions === "unavailable",
    }));
}
