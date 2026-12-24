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

// What the report shows of the continuity log: the entries arrive as {at, kind, scope, severity} (the site's local
// day, never a payload) and are only worded here. The server decides what breaks comparability.
export const kindLabels = {
    tracking_mode: "Measurement mode",
    consent: "Consent",
    allowed_domains: "Accepted hosts",
    excluded_paths: "Excluded paths",
    currency: "Currency",
    timezone: "Timezone",
    retention_change: "Retention",
    retention_purge: "Purge",
    storage_tier: "Storage tier",
    core_version: "Update",
    tracker_version: "Tracker",
    rebuild: "Rebuild",
    measurement_start: "Measurement start",
    auto_outbound: "Outbound links",
    auto_downloads: "Downloads",
    auto_not_found: "Pages not found",
    auto_forms: "Forms",
    auto_errors: "JavaScript errors",
    auto_search: "Internal search",
};
const scopeTexts = {
    all: "all reports",
    sessions: "session figures",
    pageviews: "pageview figures",
    events: "event figures",
    goals: "goal figures",
    segments: "segment figures",
};
// The reports (chart metrics) each scope reaches; `all` reaches every one.
const metricScopes = {
    pageviews: ["all", "pageviews"],
    sessions: ["all", "sessions"],
    custom_events: ["all", "events"],
    conversions: ["all", "goals"],
    hits: ["all", "goals"],
};
export const markerText = (kind) => kindLabels[kind] ?? kind.replaceAll("_", " ");
// A plain local day (no clock, no zone shift) in a stable wording.
export const dayText = (at) =>
    new Intl.DateTimeFormat("en", { dateStyle: "medium", timeZone: "UTC" }).format(new Date(`${at}T00:00:00Z`));
// One vertical marker per day on which a break touches the metric; only daily points can carry one.
export function chartMarkers(series, entries, metric) {
    const days = new Set(series.map((point) => point.date).filter((date) => typeof date === "string" && date.length === 10));
    const scopes = metricScopes[metric] ?? ["all"];
    const byDay = new Map();
    for (const entry of entries ?? []) {
        if (entry.severity !== "breaks" || !days.has(entry.at) || !scopes.includes(entry.scope)) continue;
        byDay.set(entry.at, [...(byDay.get(entry.at) ?? []), entry.kind]);
    }
    return [...byDay].map(([x, kinds]) => ({
        x,
        text: kinds.map(markerText).join(", "),
        description: `${kinds.map(markerText).join(", ")} changed on ${dayText(x)}`,
    }));
}
// One note marker per day from the dated notes of modules ({date, label, description?}), such as annotations.
export function moduleChartMarkers(series, notes) {
    const days = new Set(series.map((point) => point.date).filter((date) => typeof date === "string" && date.length === 10));
    const byDay = new Map();
    for (const note of notes ?? []) {
        if (!days.has(note.date) || typeof note.label !== "string" || note.label === "") continue;
        byDay.set(note.date, [...(byDay.get(note.date) ?? []), note]);
    }
    return [...byDay].map(([x, items]) => ({
        x,
        text: items.map((note) => note.label).join(", "),
        description: `${items.map((note) => note.description || note.label).join("; ")} (${dayText(x)})`,
        kind: "note",
    }));
}
// Rows of the "About these numbers" list.
export function describeContinuity(entries) {
    return (entries ?? []).map((entry) => {
        const breaks = entry.severity === "breaks";
        const everything = entry.scope === "all";
        const subject = everything ? "Figures are" : `${scopeTexts[entry.scope] ?? "Figures"} are`;
        return {
            key: `${entry.at}:${entry.kind}:${entry.scope}`,
            date: dayText(entry.at),
            label: markerText(entry.kind),
            scopeText: scopeTexts[entry.scope] ?? entry.scope,
            severity: entry.severity,
            sentence: breaks
                ? `${everything ? subject : subject[0].toUpperCase() + subject.slice(1)} not comparable before this date.`
                : "Figures stay comparable across this change.",
        };
    });
}
