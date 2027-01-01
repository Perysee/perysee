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

let server;
let inertia;
let ui;
const pages = {};

before(async () => {
    globalThis.location = new URL("http://localhost/sites/1/pages");
    server = await createRenderServer();
    inertia = await server.ssrLoadModule("/tests/Charts/fixtures/inertia.mjs");
    ui = (await server.ssrLoadModule("@nuxt/ui/vue-plugin")).default;
    for (const name of ["DimensionPage", "SessionsPage", "RealtimePage"]) pages[name] = (await server.ssrLoadModule(`/resources/js/Components/${name}.vue`)).default;
});

after(async () => {
    await server?.close();
});

const siteLinks = Object.fromEntries(["show", "overview", "pages", "devices", "sources", "countries", "realtime", "funnels", "goals", "tracking", "export", "edit"].map((key) => [key, `/sites/1${key === "show" ? "" : `/${key}`}`]));
const series = Array.from({ length: 5 }, (_, day) => ({ date: `2026-11-0${day + 1}`, label: `Nov ${day + 1}`, pageviews: 100 + day * 10, sessions: 40 + day, custom_events: day }));
const base = () => ({
    website: { id: 1, name: "Acme", domain: "acme.test", timezone: "UTC", tracking_mode: "sessions", first_collected_at: "2026-10-01T00:00:00Z", is_demo: false },
    siteLinks,
    period: { from: "2026-11-01", to: "2026-11-05", compare: "previous" },
    today: "2026-11-05",
    report: { totals: { pageviews: 500, sessions: 200, engaged_sessions: 150, custom_events: 30 }, freshness: { pending: false }, availability: { sessions: "available" } },
});

async function render(name, extra, url = "/sites/1/pages") {
    const props = { ...base(), ...extra, links: { dashboard: "/dashboard" } };
    inertia.usePage().props = props;
    inertia.usePage().url = url;
    const app = createSSRApp({ render: () => h(pages[name], props) });
    app.use(ui);

    return renderToString(app);
}

const dimension = (extra = {}) => ({
    section: "pages",
    dimension: "path",
    dimensionReport: { data: [{ value: "/", count: 300 }, { value: "/pricing", count: 200 }], total: 500, distinct_values: 2, series },
    ...extra,
});

test("the pages report ranks the paths with their share and offers popular, entry and exit", async () => {
    const html = await render("DimensionPage", dimension());

    assert.match(html, /<h1[^>]*>(?:<!--\[-->)?Pages(?:<!--\]-->)?<\/h1>/);
    const tabs = [...html.matchAll(/<button[^>]*role="tab"[^>]*aria-selected="(\w+)"[^>]*>([\s\S]*?)<\/button>/g)].map(([, on, body]) => [body.replace(/<[^>]+>/g, "").trim(), on]);
    for (const label of ["Popular", "Entry", "Exit"]) assert.ok(tabs.some(([name]) => name === label), `no ${label} tab`);
    assert.ok(tabs.some(([name, on]) => name === "Popular" && on === "true"));
    assert.match(html, /\/pricing/);
    assert.match(html, /rank-bar" style="width:68\.0%/);
});

test("entry pages without sessions mode say why they are empty", async () => {
    const html = await render("DimensionPage", dimension({ dimension: "entry_path", report: { ...base().report, totals: { pageviews: 500, sessions: null } } }));

    assert.match(html, /need sessions mode/);
    assert.doesNotMatch(html, /Entry pages<\/h2>/);
});

test("the devices report names the kinds of device and the coverage of the data", async () => {
    const html = await render(
        "DimensionPage",
        { section: "devices", dimension: "device", technologyCoverage: { device: 480 }, dimensionReport: { data: [{ value: "desktop", count: 300 }, { value: "mobile", count: 200 }], total: 500, distinct_values: 2, series } },
        "/sites/1/devices",
    );

    assert.match(html, /<h1[^>]*>(?:<!--\[-->)?Devices(?:<!--\]-->)?<\/h1>/);
    assert.match(html, /Device types/);
    assert.match(html, /Desktop/);
    assert.match(html, /480 pageviews carry this information/);
});

test("sessions are counted per day with the share that engaged", async () => {
    const html = await render("SessionsPage", { series, comparison: { totals: { sessions: 100, pageviews: 400 }, series } }, "/sites/1/sessions");

    assert.match(html, /<h1[^>]*>(?:<!--\[-->)?Sessions(?:<!--\]-->)?<\/h1>/);
    assert.match(html, /Sessions started/);
    assert.match(html, /75 % · 2\+ pages, an event or a conversion/);
});

test("sessions in pageviews mode explain the measurement they need", async () => {
    const html = await render("SessionsPage", { series, report: { ...base().report, totals: { pageviews: 500, sessions: null, engaged_sessions: null } } }, "/sites/1/sessions");

    assert.match(html, /Session measurement required/);
    assert.match(html, /Unavailable/);
});

test("recent activity lists the received events without visitor identifiers, or says none came", async () => {
    const some = await render("RealtimePage", { receptionTotals: { events: 2, pageviews: 1, custom_events: 1 }, recent: [{ event_name: null, path: "/", received_at: "2026-11-05 10:00:00" }, { event_name: "signup", path: "/join", received_at: "2026-11-05 10:01:00" }] }, "/sites/1/realtime");
    assert.match(some, /<h1[^>]*>(?:<!--\[-->)?Recent activity(?:<!--\]-->)?<\/h1>/);
    assert.match(some, /Pageview/);
    assert.match(some, /signup/);

    const none = await render("RealtimePage", { receptionTotals: { events: 0, pageviews: 0, custom_events: 0 }, recent: [] }, "/sites/1/realtime");
    assert.match(none, /No events received in the last fifteen minutes/);
});
