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

import assert from "node:assert/strict";
import { test, before, after } from "node:test";
import { createSSRApp, h } from "vue";
import { renderToString } from "vue/server-renderer";
import { createRenderServer } from "./fixtures/render-server.mjs";

let server;
before(async () => {
    server = await createRenderServer();
});
after(async () => {
    await server?.close();
});

const html = async (name, props) => {
    const component = (await server.ssrLoadModule(`/resources/js/Components/ui/${name}.vue`)).default;
    return renderToString(createSSRApp({ render: () => h(component, props) }));
};

test("a section title carries the stair mark, the title and its meta", async () => {
    const out = await html("SectionTitle", { title: "Pages", meta: "views" });
    assert.match(out, /M0 0H6V4H10V10H7V7H3V10H0Z/);
    assert.match(out, /<h2>Pages<\/h2>/);
    assert.match(out, /views/);
});

test("a delta always shows its sign, and nothing when the change cannot be told", async () => {
    assert.match(await html("Delta", { value: 29 }), /is-up[^>]*>\+29/);
    assert.match(await html("Delta", { value: -28 }), /is-down[^>]*>-28/);
    assert.doesNotMatch(await html("Delta", { value: null }), /delta/);
});

test("a ranking draws a bar as long as the row is against the first, and says when it is empty", async () => {
    const out = await html("RankList", { rows: [{ label: "/", value: 100, change: 29 }, { label: "/product", value: 50 }] });
    assert.match(out, /width:68\.0%/);
    assert.match(out, /width:34\.0%/);
    assert.match(out, /\/product/);
    assert.match(await html("RankList", { rows: [] }), /Nothing to show/);
});

test("the strip marks the figure the chart draws and links the others", async () => {
    const out = await html("StatStrip", { items: [{ key: "a", label: "Pageviews", value: "6,494", change: 29, active: true }, { key: "b", label: "Sessions", value: "3,055", href: "/x" }] });
    assert.match(out, /is-active/);
    assert.match(out, /href="\/x"/);
    assert.match(out, /6,494/);
});

test("worth knowing names itself, shows the sentence and the action", async () => {
    const out = await html("WorthKnowing", { title: "google.com drives the growth", body: "427 more views.", action: { label: "Filter on google.com", href: "/f" } });
    assert.match(out, /Worth knowing/);
    assert.match(out, /google\.com drives the growth/);
    assert.match(out, /Filter on google\.com/);
});

test("the period switch offers 24H, 7D, 30D and 12M and marks the active one", async () => {
    const out = await html("PeriodSwitch", { active: "30d" });
    for (const label of ["24H", "7D", "30D", "12M"]) assert.match(out, new RegExp(label));
    assert.match(out, /aria-selected="true"[^>]*>(?:(?!<\/button>)[\s\S])*30D/);
});

test("a sparkline is a step line with the dot of the present", async () => {
    const out = await html("Sparkline", { values: [1, 3, 2] });
    assert.match(out, /<path class="line"/);
    assert.match(out, /<circle class="dot"/);
});

test("the gap draws a column a day, blue above zero and red below, and names the scale", async () => {
    const out = await html("GapBars", { days: [{ date: "2026-11-01", gap: 10 }, { date: "2026-11-02", gap: -5 }, { date: "2026-11-03", gap: 0 }] });
    assert.equal((out.match(/is-up/g) ?? []).length, 2);
    assert.equal((out.match(/is-down/g) ?? []).length, 1);
    assert.match(out, /\+10/);
    assert.match(out, /-10/);
});

test("a small step area names its highest step and labels the axis", async () => {
    const out = await html("StepArea", { title: "By weekday", values: [5, 10, 3], labels: ["Mon", "Tue", "Wed"] });
    assert.match(out, /sa-peak[^>]*>10</);
    assert.match(out, />Tue</);
    assert.match(out, /highest at Tue with 10/);
    assert.match(out, /id="sa-by-weekday"/);
});
