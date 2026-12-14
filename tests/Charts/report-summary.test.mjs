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

import { test } from "node:test";
import assert from "node:assert/strict";
import { reportSummary } from "../../resources/js/report-summary.mjs";

const text = (segments) => segments.map((segment) => segment.text).join("");
const rows = [{ value: "google.com", label: "google.com", count: 600 }, { value: "chatgpt", label: "ChatGPT", count: 300 }, { value: "Direct", label: "Direct / unidentified origin", count: 100 }];

test("a breakdown says how many pageviews come from how many values, and what the first two bring", () => {
    const segments = reportSummary({ kind: "sources", total: 1000, rows, range: "last 30 days" });

    assert.equal(text(segments), "Over the last 30 days, 1,000 pageviews from 3 sources. google.com brings 60 %, then ChatGPT 30 %.");
    assert.deepEqual(segments.filter((segment) => segment.strong).map((segment) => segment.text), ["1,000", "3", "60 %", "30 %"]);
});

test("one value is told alone, and the noun agrees", () => {
    assert.equal(text(reportSummary({ kind: "countries", total: 50, rows: [{ value: "FR", label: "France", count: 50 }], range: "today" })), "Over today, 50 pageviews from 1 country. France brings 100 %.");
});

test("the overview tells its totals and how they moved when a comparison exists", () => {
    const up = reportSummary({ kind: "overview", total: 6408, sessions: 3031, change: { direction: "up", percent: 24 }, range: "last 30 days" });
    assert.equal(text(up), "6,408 pageviews and 3,031 sessions in the last 30 days, up 24 % on the previous period.");

    const flat = reportSummary({ kind: "overview", total: 10, sessions: null, change: null, range: "last 7 days" });
    assert.equal(text(flat), "10 pageviews in the last 7 days.");
});

test("a report without traffic or rows has no sentence", () => {
    assert.equal(reportSummary({ kind: "sources", total: 0, rows: [], range: "today" }), null);
    assert.equal(reportSummary({ kind: "unknown", total: 5, rows, range: "today" }), null);
});
