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
let Page;
let ui;

before(async () => {
    globalThis.location = new URL("http://localhost/sites/1");
    server = await createRenderServer();
    inertia = await server.ssrLoadModule("/tests/Charts/fixtures/inertia.mjs");
    Page = (await server.ssrLoadModule("/resources/js/Components/SiteHomePage.vue")).default;
    ui = (await server.ssrLoadModule("@nuxt/ui/vue-plugin")).default;
});

after(async () => {
    await server?.close();
});

const siteLinks = Object.fromEntries(["show", "overview", "pages", "sources", "countries", "realtime", "funnels", "goals", "tracking"].map((key) => [key, `/sites/1${key === "show" ? "" : `/${key}`}`]));
const series = Array.from({ length: 5 }, (_, day) => ({ date: `2026-11-0${day + 1}`, label: `Nov ${day + 1}`, pageviews: 100 + day * 10, sessions: 40 + day, custom_events: day, session_availability: "available" }));
const base = () => ({
    website: { id: 1, name: "Acme", domain: "acme.test", timezone: "UTC", tracking_mode: "sessions", first_collected_at: "2026-10-01T00:00:00Z", is_demo: false },
    siteLinks,
    period: { from: "2026-11-01", to: "2026-11-05", compare: "previous" },
    today: "2026-11-05",
    report: { totals: { pageviews: 5000, sessions: 2000, custom_events: 30 }, freshness: { pending: false }, availability: { sessions: "available" } },
    series,
    comparison: { totals: { pageviews: 4000, sessions: 2000, custom_events: 10 }, series, reliability: { pageviews: { percent_allowed: true, reason: null }, sessions: { percent_allowed: true, reason: null }, custom_events: { percent_allowed: true, reason: null } } },
    channels: [
        { key: "search", label: "Search", count: 2000, share: 80, previous: 1000, change: 100, series: [{ date: "2026-11-01", count: 400 }, { date: "2026-11-02", count: 500 }] },
        { key: "ai", label: "AI assistants", count: 500, share: 20, previous: 0, change: null, series: [{ date: "2026-11-01", count: 100 }, { date: "2026-11-02", count: 100 }] },
    ],
    topPages: [{ value: "/", count: 100, previous: 80, change: 25 }, { value: "/pricing", count: 50, previous: 50, change: 0 }],
    pagesPerSession: { value: 2.13, previous: 2.0, change: 7, percent_allowed: true, reason: null },
    worth: null,
    countries: [{ value: "FR", count: 3000 }, { value: "DE", count: 500 }],
    countryCount: 2,
    funnels: { count: 2, first: { name: "Discover to download", url: "/sites/1/funnels/4", conversion_rate: 24.3, steps: [{ label: "/pricing", count: 100 }, { label: "/signup", count: 50 }, { label: "signup", count: 24 }] } },
});

async function render(extra = {}) {
    const props = { ...base(), ...extra, links: { dashboard: "/dashboard" } };
    inertia.usePage().props = props;
    inertia.usePage().url = "/sites/1";
    const app = createSSRApp({ render: () => h(Page, props) });
    app.use(ui);

    return renderToString(app);
}

test("the strip leads with the figures of the period, pageviews marked and pressed first", async () => {
    const html = await render();

    assert.match(html, /<h1[^>]*>(?:<!--\[-->)?Home(?:<!--\]-->)?<\/h1>/);
    assert.match(html, /Nov 1 to Nov 5, vs previous 5 days/);
    assert.match(html, /is-active[^>]*aria-pressed="true"[^>]*>(?:(?!<\/button>).)*Pageviews(?:(?!<\/button>).)*5,000(?:(?!<\/button>).)*\+25\u00a0%/s);
    assert.match(html, /Pages \/ session(?:(?!<\/button>|<\/div>).)*2\.13(?:(?!<\/div>).)*\+7/s);
    assert.match(html, /<h2>Pageviews per day<\/h2>/);
});

test("the period switch offers 24H, 7D, 30D and 12M and the filter reads + Filter", async () => {
    const html = await render();

    for (const label of ["24H", "7D", "30D", "12M"]) assert.match(html, new RegExp(`>${label}<`));
    assert.match(html, /\+ Filter/);
});

test("the map tints the countries and the sources are channels with their share", async () => {
    const html = await render();

    assert.match(html, /15|2 countries/);
    assert.match(html, /<h2>Where they are<\/h2>/);
    assert.match(html, /Fewer/);
    assert.match(html, /Search/);
    assert.match(html, /80\u00a0%/);
    assert.match(html, /AI assistants/);
});

test("the pages are ranked with their change", async () => {
    const html = await render();

    assert.match(html, /<h2>Pages<\/h2>/);
    assert.match(html, /\/pricing/);
    assert.match(html, /\+25\u00a0%/);
});

test("the funnel shows its conversion and its steps, or says it is not calculated", async () => {
    const html = await render();
    assert.match(html, /<h2>Discover to download<\/h2>/);
    assert.match(html, /24\.3\u00a0%<\/b> convert/);
    assert.match(html, /\/signup/);

    const waiting = await render({ funnels: { count: 1, first: { name: "Discover to download", url: "/sites/1/funnels/4", conversion_rate: null, steps: [] } } });
    assert.match(waiting, /Not calculated for this period/);
});

test("worth knowing appears only when the server found something to say", async () => {
    assert.doesNotMatch(await render(), /Worth knowing/);
    const html = await render({ worth: { key: "growing-source", title: "google.com drives the growth", body: "427 more views.", chart: { type: "steps", series: [{ key: "current", label: "This period", data: [{ date: "a", count: 1 }, { date: "b", count: 3 }] }], legend: [{ key: "current", label: "This period" }] }, action: { label: "Filter on google.com", url: "/sites/1/overview?x=1" } } });

    assert.match(html, /Worth knowing/);
    assert.match(html, /google\.com drives the growth/);
    assert.match(html, /href="\/sites\/1\/overview\?x=1"/);
});

test("without a comparison the figures carry no percentage and no previous line", async () => {
    const html = await render({ comparison: undefined, period: { from: "2026-11-01", to: "2026-11-05", compare: null }, topPages: [{ value: "/", count: 100, previous: null, change: null }], pagesPerSession: { value: 2.13, previous: null, change: null, percent_allowed: false, reason: "no_comparison" }, channels: [] });

    assert.doesNotMatch(html, /vs previous|\+25\u00a0%<\/span>|Previous<\/div>/);
});

test("a site that never received an event says so instead of drawing an empty chart", async () => {
    const html = await render({ website: { ...base().website, first_collected_at: null, is_demo: false }, report: { totals: { pageviews: 0, sessions: 0, custom_events: 0 }, freshness: { pending: false }, availability: { sessions: "available" } }, series: [], channels: [], topPages: [], countries: [], countryCount: 0, comparison: undefined });

    assert.match(html, /Waiting for the first event/);
    assert.match(html, /\/sites\/1\/tracking/);
});

test("a client, who has no tracking setup to open, reads the waiting and silent states without a button", async () => {
    const clientLinks = { ...siteLinks, tracking: null, verify: null };
    const empty = { report: { totals: { pageviews: 0, sessions: 0, custom_events: 0 }, freshness: { pending: false }, availability: { sessions: "available" } }, series: [], channels: [], topPages: [], countries: [], countryCount: 0, comparison: undefined };

    const waiting = await render({ ...empty, siteLinks: clientLinks, website: { ...base().website, first_collected_at: null } });
    assert.match(waiting, /Waiting for the first event/);
    assert.doesNotMatch(waiting, /Set up tracking/);
    assert.match(waiting, /measurement of this site has not started yet/);

    const silent = await render({ ...empty, siteLinks: clientLinks, website: { ...base().website, silent: true } });
    assert.match(silent, /no event for several days/);
    assert.doesNotMatch(silent, /Installation check/);
});

test("a measurement without sessions says so in the strip instead of a zero", async () => {
    const html = await render({ report: { totals: { pageviews: 5000, sessions: null, custom_events: 30 }, freshness: { pending: false }, availability: { sessions: "unavailable" } }, pagesPerSession: { value: null, percent_allowed: false, reason: "unavailable" } });

    assert.match(html, /Unavailable on this site/);
    assert.doesNotMatch(html, /Sessions<i/);
});
