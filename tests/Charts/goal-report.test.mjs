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

import { test, before, after } from "node:test";
import assert from "node:assert/strict";
import { createSSRApp, h } from "vue";
import { renderToString } from "vue/server-renderer";
import { createRenderServer } from "./fixtures/render-server.mjs";

// The page of one goal, for a page goal and an event goal, with and without session measurement: it always renders.
let server;
let GoalReport;
let PageLoadError;
let ui;

before(async () => {
    server = await createRenderServer();
    GoalReport = (await server.ssrLoadModule("/resources/js/Components/GoalReport.vue")).default;
    PageLoadError = (await server.ssrLoadModule("/resources/js/Components/PageLoadError.vue")).default;
    ui = (await server.ssrLoadModule("@nuxt/ui/vue-plugin")).default;
});

after(async () => {
    await server?.close();
});

const breakdown = { source: [], campaign: [], country: [], device: [] };
const series = [
    { date: "2026-12-07", hits: 0, conversions: null },
    { date: "2026-12-08", hits: 0, conversions: null },
];

function props(type, mode, overrides = {}) {
    return {
        website: { id: 4, domain: "lambda.test", timezone: "UTC", is_demo: false },
        siteLinks: {},
        canUpdate: true,
        period: { from: "2026-12-02", to: "2026-12-08" },
        today: "2026-12-08",
        goal: { id: 1, name: "Pricing", current_version: 1, archived_at: null },
        definition: { type, value: type === "path" ? "/pricing" : "signup", threshold: 1 },
        report: {
            mode,
            totals: mode === "sessions" ? { conversions: 2, sessions: 5, rate: 40, hits: 3 } : { conversions: null, sessions: null, rate: null, hits: 3 },
            amounts: { valued_hits: 0, total: 0, average: null, currency: null },
            series,
            breakdown,
            coverage: { status: "rebuilding", message: "This goal is still being counted over past events." },
            filters: [],
        },
        version: 1,
        versions: [1],
        updateUrl: "/sites/4/goals/1",
        archiveUrl: "/sites/4/goals/1",
        exportUrl: "/sites/4/goals/1/export",
        ...overrides,
    };
}

async function render(component, componentProps) {
    const app = createSSRApp({ render: () => h(component, componentProps) });
    app.use(ui);
    return renderToString(app);
}

for (const type of ["path", "event"]) {
    for (const mode of ["pageviews", "sessions"]) {
        test(`a ${type} goal renders in ${mode} mode`, async () => {
            const html = await render(GoalReport, props(type, mode));
            assert.match(html, /<h1[^>]*>Pricing<\/h1>/);
            assert.match(html, type === "path" ? /Page \/pricing/ : /Event signup/);
            assert.match(html, mode === "sessions" ? /Conversions/ : /Goal hits/);
            assert.match(html, /Figures being rebuilt/, "incomplete figures are announced");
        });
    }
}

test("complete figures need no notice", async () => {
    const complete = props("event", "sessions");
    complete.report.coverage = { status: "available", message: "" };
    const html = await render(GoalReport, complete);
    assert.doesNotMatch(html, /Figures being rebuilt|Partial coverage|Coverage:/);
});

test("a stopped scheduler is announced on the goal page", async () => {
    const html = await render(GoalReport, props("event", "sessions", { schedulerStopped: true }));
    assert.match(html, /The scheduler is not running/);
    const running = await render(GoalReport, props("event", "sessions", { schedulerStopped: false }));
    assert.doesNotMatch(running, /The scheduler is not running/);
});

test("in pageview mode the page points to the site settings", async () => {
    const html = await render(GoalReport, props("path", "pageviews", { siteLinks: { edit: "/sites/4/edit" } }));
    assert.match(html, /Session measurement required/);
    assert.match(html, /href="\/sites\/4\/edit"/);
});

test("a version given as text still selects the version", async () => {
    const html = await render(GoalReport, props("event", "sessions", { version: "2", versions: [1, 2] }));
    assert.match(html, /Version 2/);
});

test("a screen that cannot load shows an error with a reload button", async () => {
    const html = await render(PageLoadError, {});
    assert.match(html, /This page could not load/);
    assert.match(html, /Reload/);
    assert.match(html, /role="alert"/);
    assert.doesNotMatch(html, /font-mono/, "no detail without an error");
});

test("the error of a screen that could not load is shown in small type, for the member to tell it", async () => {
    const html = await render(PageLoadError, { error: new TypeError("Importing a module script failed.") });
    assert.match(html, /TypeError: Importing a module script failed\./);
    assert.match(html, /in its log/);
});
