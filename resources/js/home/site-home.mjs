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

const number = new Intl.NumberFormat("en");

// The part of the total each value holds, in whole percent; a total of zero gives zero rather than a division.
export function shares(rows, total) {
    return rows.map((row) => ({ ...row, share: total > 0 ? Math.min(100, Math.round((row.count / total) * 100)) : 0 }));
}

// The height of each bar of the last quarter of an hour, as a percentage of the busiest minute.
export function bars(minutes) {
    const peak = Math.max(0, ...minutes);
    return minutes.map((count) => (peak > 0 ? Math.round((count / peak) * 100) : 0));
}

// stroke-dasharray of a circle drawn with a path length of `length`: the filled part, then the rest.
export function ringDash(rate, length) {
    const filled = Math.max(0, Math.min(length, rate ?? 0));
    return `${filled} ${length - filled}`;
}

// What moved, in one sentence cut in two so that the name can be stressed.
export function changedSentence(change) {
    if (!change) return null;
    const amount = number.format(Math.abs(change.delta));
    if (change.is_new) return { lead: change.label, rest: `is new: ${amount} pageviews from a source that sent none before.` };
    const percent = `${number.format(Math.abs(change.percent))} %`;
    return change.direction === "up"
        ? { lead: change.label, rest: `brought ${amount} more pageviews, up ${percent}.` }
        : { lead: change.label, rest: `sent ${amount} fewer pageviews, down ${percent}.` };
}

const SEARCH = /^(www\.)?(google|bing|duckduckgo|yahoo|ecosia|qwant|brave|baidu|yandex|startpage)(\.[a-z.]+)?$/;
const SOCIAL = /^(www\.|m\.|l\.)?(linkedin|facebook|instagram|twitter|reddit|youtube|tiktok|pinterest|threads|mastodon)(\.[a-z.]+)?$|^(x\.com|t\.co|lnkd\.in)$/;
const EMAIL = /newsletter|e-?mail|mailchimp/i;

function groupOf(row) {
    if (row.category === "ai") return "AI assistants";
    if (row.category === "direct") return "Direct";
    const host = String(row.value ?? "").toLowerCase();
    if (SEARCH.test(host)) return "Search";
    if (SOCIAL.test(host)) return "Social";
    if (EMAIL.test(host)) return "Email";
    return "Referral";
}

// The sources tile: the same rows as the Sources report, gathered into the groups the mockup names, five at most.
export function sourceGroups(rows, total) {
    const groups = new Map();
    for (const row of rows) {
        const label = groupOf(row);
        groups.set(label, (groups.get(label) ?? 0) + row.count);
    }
    return [...groups]
        .sort((a, b) => b[1] - a[1])
        .slice(0, 5)
        .map(([label, count], tone) => ({ label, count, tone, share: total > 0 ? Math.min(100, Math.round((count / total) * 100)) : 0 }));
}

// "now" for the current minute, then "3 min" and so on.
export const ageLabel = (minutes) => (minutes < 1 ? "now" : `${minutes} min`);

const short = new Intl.DateTimeFormat("en-US", { month: "short", day: "numeric", timeZone: "UTC" });

// The period in the words of the hero: the last days when it ends today, its dates otherwise.
export function rangeLabel(period, today) {
    const day = (value) => Date.UTC(...value.split("-").map((part, index) => (index === 1 ? Number(part) - 1 : Number(part))));
    const days = Math.round((day(period.to) - day(period.from)) / 86400000) + 1;
    if (period.to === today) {
        if (days === 1) return "today";
        return `last ${days} days`;
    }
    return `${short.format(day(period.from))} – ${short.format(day(period.to))}`;
}

// The period in a question asked from a tile: "today", "in the last 30 days", or "from Nov 1 to Nov 5".
export function questionPeriod(period, today) {
    const label = rangeLabel(period, today);
    if (label === "today") return label;
    return period.to === today ? `in the ${label}` : `from ${label.replace(" – ", " to ")}`;
}

// The bars of the funnel tile: the first step is the full height, the others follow it, none thinner than a stub.
export function stepBars(steps, full) {
    const first = steps[0]?.count ?? 0;
    return steps.map((step) => ({ ...step, height: first > 0 ? Math.max(4, Math.round((step.count / first) * full)) : 4 }));
}

const CIRCUMFERENCE = 2 * Math.PI * 44;

// stroke-dasharray of the goal ring (radius 44, as drawn): the filled arc, then the circumference.
export function ringArc(rate) {
    const arc = ((rate ?? 0) / 100) * CIRCUMFERENCE;
    return `${arc === 0 ? "0" : arc.toFixed(1)} ${CIRCUMFERENCE.toFixed(1)}`;
}
