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
import { ageLabel, bars, changedSentence, rangeLabel, ringArc, ringDash, shares, sourceGroups, stepBars } from "../../resources/js/home/site-home.mjs";

test("shares give each value its part of the total, rounded, and never more than 100", () => {
    const rows = shares([{ value: "a", count: 600 }, { value: "b", count: 300 }, { value: "c", count: 100 }], 1000);

    assert.deepEqual(rows.map((row) => row.share), [60, 30, 10]);
    assert.deepEqual(shares([{ value: "a", count: 5 }], 0).map((row) => row.share), [0], "nothing counted, no division by zero");
    assert.equal(shares([{ value: "a", count: 2000 }], 1000)[0].share, 100);
});

test("bars scale to the busiest minute, and an idle quarter of an hour stays flat", () => {
    assert.deepEqual(bars([0, 2, 4, 1]), [0, 50, 100, 25]);
    assert.deepEqual(bars([0, 0, 0]), [0, 0, 0]);
});

test("the ring of a goal fills with its rate and keeps a visible start for a tiny one", () => {
    assert.equal(ringDash(0, 100), "0 100");
    assert.equal(ringDash(50, 100), "50 50");
    assert.equal(ringDash(100, 100), "100 0");
    assert.equal(ringDash(null, 100), "0 100");
    assert.equal(ringDash(250, 100), "100 0", "never past the full circle");
});

test("a rise is told with the figure and its percentage", () => {
    const text = changedSentence({ label: "Newsletter", direction: "up", delta: 120, percent: 200, is_new: false });

    assert.equal(text.lead, "Newsletter");
    assert.equal(text.rest, "brought 120 more pageviews, up 200 %.");
});

test("a fall is told as fewer pageviews", () => {
    const text = changedSentence({ label: "Google", direction: "down", delta: -300, percent: -75, is_new: false });

    assert.equal(text.rest, "sent 300 fewer pageviews, down 75 %.");
});

test("a source that was absent before is called new and carries no percentage", () => {
    const text = changedSentence({ label: "Claude", direction: "up", delta: 90, percent: null, is_new: true });

    assert.equal(text.rest, "is new: 90 pageviews from a source that sent none before.");
});

test("nothing changed means no sentence", () => {
    assert.equal(changedSentence(null), null);
});

const row = (value, count, extra = {}) => ({ value, label: value, count, category: "other", provider: null, ...extra });

test("sources are grouped as visitors think of them (search, AI assistants, direct, email, social, referral), five at most", () => {
    const groups = sourceGroups(
        [row("google.com", 300), row("bing.com", 100), row("chatgpt", 200, { category: "ai", provider: "chatgpt" }), row("Direct", 150, { category: "direct" }), row("newsletter", 50), row("linkedin.com", 40), row("github.com", 30), row("x.com", 10)],
        880,
    );

    assert.deepEqual(groups.map((group) => [group.label, group.count]), [["Search", 400], ["AI assistants", 200], ["Direct", 150], ["Email", 50], ["Social", 50]]);
    assert.equal(groups[0].share, 45);
});

test("only the five largest groups are listed", () => {
    const groups = sourceGroups([row("google.com", 6), row("chatgpt", 5, { category: "ai" }), row("Direct", 4, { category: "direct" }), row("newsletter", 3), row("linkedin.com", 2), row("github.com", 1)], 21);

    assert.equal(groups.length, 5);
    assert.deepEqual(groups.map((group) => group.tone), [0, 1, 2, 3, 4]);
});

test("a minute count is told as now, or as minutes ago", () => {
    assert.equal(ageLabel(0), "now");
    assert.equal(ageLabel(3), "3 min");
    assert.equal(ageLabel(29), "29 min");
});

test("the period is told as the last days when it ends today, as its dates otherwise", () => {
    assert.equal(rangeLabel({ from: "2026-11-03", to: "2026-12-02" }, "2026-12-02"), "last 30 days");
    assert.equal(rangeLabel({ from: "2026-11-26", to: "2026-12-02" }, "2026-12-02"), "last 7 days");
    assert.equal(rangeLabel({ from: "2026-12-02", to: "2026-12-02" }, "2026-12-02"), "today");
    assert.equal(rangeLabel({ from: "2026-10-01", to: "2026-10-31" }, "2026-12-02"), "Oct 1 – Oct 31");
});

test("a funnel's steps are drawn as bars relative to the first, never under a visible stub", () => {
    assert.deepEqual(stepBars([{ label: "a", count: 100 }, { label: "b", count: 50 }, { label: "c", count: 0 }], 52).map((step) => step.height), [52, 26, 4]);
    assert.deepEqual(stepBars([], 52), []);
});

test("the circle of a goal is drawn from its rate on the 104 px ring of the mockup", () => {
    assert.equal(ringArc(26.5), "73.3 276.5", "26.5 % of the circumference of a radius 44 circle, then the rest");
    assert.equal(ringArc(null), "0 276.5");
});
