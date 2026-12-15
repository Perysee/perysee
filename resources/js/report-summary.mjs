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
const nouns = { sources: ["source", "sources"], pages: ["page", "pages"], countries: ["country", "countries"], campaigns: ["campaign", "campaigns"], devices: ["device", "devices"] };
const part = (text, strong = false) => ({ text, strong });
// "the last 30 days", but "today" and dated ranges stand alone.
const when = (range) => (range.startsWith("last") ? `the ${range}` : range);

// The sentence under a report's title, as a list of pieces so that the figures can be stressed.
// A breakdown names its first two values; the overview tells its totals and how they moved.
export function reportSummary({ kind, total, rows = [], sessions = null, change = null, range }) {
    if (!total) return null;
    if (kind === "overview") {
        const lead = [part(number.format(total), true), part(" pageviews")];
        if (sessions !== null && sessions !== undefined) lead.push(part(" and "), part(number.format(sessions), true), part(" sessions"));
        lead.push(part(` in ${when(range)}`));
        if (change) lead.push(part(`, ${change.direction} `), part(`${number.format(Math.abs(change.percent))} %`, true), part(" on the previous period"));
        return [...lead, part(".")];
    }
    if (!nouns[kind] || !rows.length) return null;
    const share = (row) => `${Math.min(100, Math.round((row.count / total) * 100))} %`;
    const [first, second] = rows;
    const noun = nouns[kind][rows.length === 1 ? 0 : 1];
    const sentence = [part(`Over ${when(range)}, `), part(number.format(total), true), part(" pageviews from "), part(number.format(rows.length), true), part(` ${noun}. ${first.label ?? first.value} brings `), part(share(first), true)];
    if (second) sentence.push(part(`, then ${second.label ?? second.value} `), part(share(second), true));
    return [...sentence, part(".")];
}
