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
    sources: [{ value: "google.com", label: "google.com", count: 2000, category: "other" }, { value: "chatgpt", label: "ChatGPT", count: 500, category: "ai", provider: "chatgpt" }],
    countries: [{ value: "FR", count: 3000 }, { value: "DE", count: 500 }],
    countryCount: 2,
    now: { events: 12, pageviews: 10, minutes: Array.from({ length: 30 }, (_, minute) => minute % 5), feed: [{ age: 0, label: "/pricing", source: "direct" }, { age: 3, label: "/compare", source: "github" }] },
    goal: { id: 4, name: "Core downloaded", url: "/sites/1/goals/4", hits: 40, conversions: 38, rate: 1.9 },
    funnels: { count: 2, first: { name: "Discover to download", url: "/sites/1/funnels/4", conversion_rate: 24.3, steps: [{ label: "/pricing", count: 100 }, { label: "/signup", count: 50 }, { label: "signup", count: 24 }] } },
    changed: { value: "newsletter", label: "Newsletter", direction: "up", delta: 120, percent: 200, is_new: false, current: 180, previous: 60 },
});

async function render(extra = {}) {
    const props = { ...base(), ...extra, links: { dashboard: "/dashboard" } };
    inertia.usePage().props = props;
    inertia.usePage().url = "/sites/1";
    const app = createSSRApp({ render: () => h(Page, props) });
    app.use(ui);

    return renderToString(app);
}

test("the home leads with the figure of the period and says how it moved against the one before", async () => {
    const html = await render();

    assert.match(html, /class="sh-big">5,000</);
    assert.match(html, /<b class="is-up">(?:(?!<\/b>).)*25 %<\/b>\s*vs previous period(?:<!--\[-->)? · 4,000/s);
    assert.doesNotMatch(html, /<h1/, "the site is named by the bar, the page has no title of its own");
});

test("the label of the hero says what and for how long, and leads to the overview", async () => {
    assert.match(await render(), /<a[^>]*href="\/sites\/1\/overview\?[^"]*"[^>]*>Pageviews · last 5 days<\/a>/);
});

test("the three metrics are buttons that switch the chart, pageviews pressed first", async () => {
    const html = await render();

    assert.match(html, /class="sh-met"[^>]*aria-pressed="true"[^>]*><small>Pageviews</);
    assert.equal((html.match(/class="sh-met"/g) ?? []).length, 3);
    assert.match(html, /<small>Events<\/small>/);
});

test("every tile is a link to its full report", async () => {
    const html = await render();

    for (const href of ["/sites/1/overview", "/sites/1/realtime", "/sites/1/countries", "/sites/1/sources", "/sites/1/funnels/4", "/sites/1/goals/4"]) {
        assert.match(html, new RegExp(`<a[^>]*href="${href}(\\?[^"]*)?"`), `a tile links to ${href}`);
    }
});

test("the right now tile counts the pageviews of the last half hour, draws a bar per minute and lists the latest lines", async () => {
    const html = await render();

    assert.match(html, /class="sh-now">10</);
    assert.equal((html.match(/class="sh-bar"/g) ?? []).length, 30);
    assert.match(html, /<li class="is-new"><span>now<\/span><span>\/pricing<\/span><span>direct<\/span><\/li>/);
    assert.match(html, /<span>3 min<\/span><span>\/compare<\/span><span>github<\/span>/);
});

test("the map draws the land in dots and a bubble per country, with the largest shares listed under it", async () => {
    const html = await render();

    assert.match(html, /<path d="M[^"]*" class="sh-land"/);
    assert.equal((html.match(/class="sh-bubble"/g) ?? []).length, 2);
    assert.match(html, /<b>60 %<\/b><span>France<\/span>/);
    assert.match(html, /2 countries/);
});

test("sources are shown by group, with their share and the total attributed pageviews", async () => {
    const html = await render();

    assert.match(html, /Search<b>80 %<\/b>/);
    assert.match(html, /AI assistants<b>20 %<\/b>/);
    assert.match(html, /<em>2,500<\/em>/);
});

test("the funnel tile shows the conversion and one bar per step", async () => {
    const html = await render();

    assert.match(html, /class="sh-fbig">24\.3 %<small>converted/);
    const steps = html.match(/<div class="sh-steps">.*?<\/section>/s)[0];
    assert.equal((steps.match(/<i style="height:\d+px;"><\/i>/g) ?? []).length, 3);
    assert.match(steps, /<span>\/pricing<\/span>/);
});

test("a funnel that is not calculated for the period says so instead of guessing", async () => {
    const html = await render({ funnels: { count: 1, first: { name: "Trial", url: "/sites/1/funnels/4", conversion_rate: null, steps: [] } } });

    assert.match(html, /Not calculated/);
    assert.doesNotMatch(html, /converted/);
});

test("the goal ring is filled by the rate of the goal", async () => {
    const html = await render();

    assert.match(html, /<b>1\.9%<\/b>/);
    assert.match(html, /stroke-dasharray="5\.3 276\.5"/);
    assert.match(html, /<h3>Core downloaded<\/h3>/);
});

test("the sentence of what changed names the value and the move, or the tile says why it has none", async () => {
    assert.match(await render(), /<b>Newsletter<\/b>\s*brought 120 more pageviews, up 200 %\./);
    assert.match(await render({ changed: null }), /No source moved enough/);
    assert.match(await render({ changed: null, comparison: undefined, period: { from: "2026-11-01", to: "2026-11-05", compare: null } }), /Turn on Compare/);
});

test("a site without a goal invites to define one, and without a funnel to build one", async () => {
    const html = await render({ goal: null, funnels: { count: 0, first: null } });

    assert.match(html, /Set a goal/);
    assert.match(html, /Build a funnel/);
    assert.doesNotMatch(html, /Core downloaded|Discover to download/);
});

test("without a comparison the figures carry no percentage", async () => {
    const html = await render({ comparison: undefined, period: { from: "2026-11-01", to: "2026-11-05", compare: null } });

    assert.doesNotMatch(html, /vs previous|25 %<\/b>/);
});

test("a site that never received an event says so instead of drawing an empty chart", async () => {
    const html = await render({ website: { ...base().website, first_collected_at: null, is_demo: false }, report: { totals: { pageviews: 0, sessions: 0, custom_events: 0 }, freshness: { pending: false }, availability: { sessions: "available" } }, series: [], sources: [], countries: [], countryCount: 0, comparison: undefined, now: { events: 0, pageviews: 0, minutes: Array(30).fill(0), feed: [] } });

    assert.match(html, /Waiting for the first event/);
    assert.match(html, /\/sites\/1\/tracking/);
    assert.match(html, /Nothing in the last 30 minutes/);
});

test("a client, who has no tracking setup to open, reads the waiting and silent states without a button", async () => {
    const clientLinks = { ...siteLinks, tracking: null, verify: null };
    const empty = { report: { totals: { pageviews: 0, sessions: 0, custom_events: 0 }, freshness: { pending: false }, availability: { sessions: "available" } }, series: [], sources: [], countries: [], countryCount: 0, comparison: undefined, now: { events: 0, pageviews: 0, minutes: Array(30).fill(0), feed: [] } };

    const waiting = await render({ ...empty, siteLinks: clientLinks, website: { ...base().website, first_collected_at: null } });
    assert.match(waiting, /Waiting for the first event/);
    assert.doesNotMatch(waiting, /Set up tracking/);
    assert.match(waiting, /measurement of this site has not started yet/);

    const silent = await render({ ...empty, siteLinks: clientLinks, website: { ...base().website, silent: true } });
    assert.match(silent, /no event for several days/);
    assert.doesNotMatch(silent, /Installation check/);
});

test("a site whose first visits wait for the consolidation says so instead of a bare zero", async () => {
    const html = await render({ report: { totals: { pageviews: 0, sessions: 0, custom_events: 0 }, freshness: { pending: true }, availability: { sessions: "available" } }, comparison: undefined });

    assert.match(html, /data-first-figures[^>]*>Visits received\. They are counted at the next consolidation/);
    const settled = await render({ report: { totals: { pageviews: 0, sessions: 0, custom_events: 0 }, freshness: { pending: false }, availability: { sessions: "available" } }, comparison: undefined });
    assert.doesNotMatch(settled, /data-first-figures/);
});

test("the tiles offer to ask about them only when an active module answers questions", async () => {
    const { askState } = await server.ssrLoadModule("/resources/js/ask.mjs");
    assert.doesNotMatch(await render(), /Ask about/);

    askState.module = "assistant";
    askState.handler = () => true;
    try {
        assert.doesNotMatch(await render({ modules: { active: [] } }), /Ask about/, "the module is off for this site");
        const html = await render({ modules: { active: ["assistant"] } });
        for (const card of ["traffic", "countries", "sources", "funnel", "goal"]) {
            assert.match(html, new RegExp(`aria-label="Ask about the ${card}`));
        }
    } finally {
        askState.module = null;
        askState.handler = null;
    }
});
