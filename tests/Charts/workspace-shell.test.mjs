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

// The real layout, rendered with the real Nuxt UI components. It guards the two-row top bar (no sidebar), and that
// no internal link carries a protocol (Nuxt UI would make it an external anchor and reload the whole document on
// every click). What lives in a closed drop-down is not rendered on the server: top-nav.test.mjs covers it.
let server;
let inertia;
let Layout;
let ui;
let registerModuleComponents;

before(async () => {
    // The site menu reads the origin to keep the chosen period in its links.
    globalThis.location = new URL("http://localhost/sites/1");
    server = await createRenderServer();
    inertia = await server.ssrLoadModule("/tests/Charts/fixtures/inertia.mjs");
    Layout = (await server.ssrLoadModule("/resources/js/Components/WorkspaceLayout.vue")).default;
    ui = (await server.ssrLoadModule("@nuxt/ui/vue-plugin")).default;
    registerModuleComponents = (await server.ssrLoadModule("/resources/js/module-components.js")).registerModuleComponents;
});

after(async () => {
    await server?.close();
});

const signedIn = (extra = {}) => ({
    screen: "dashboard",
    auth: { id: 1, name: "Ada", email: "ada@example.test", is_admin: true },
    branding: { name: "Perysee", logo: null, accent: null },
    flash: {},
    assets: { logo: "/logo.svg", world: "/maps/world.json", brands: "/brands" },
    docsUrl: "https://docs.example.test",
    repositoryUrl: "https://github.example.test/perysee",
    currentUrl: "/dashboard",
    links: {
        dashboard: "/dashboard", "sites.index": "/sites", "sites.create": "/sites/create", health: "/health", settings: "/settings",
        modules: "/settings/modules", "password.edit": "/account/password", logout: "/logout",
    },
    navigation: [{ id: 1, name: "Acme", domain: "acme.test", url: "/sites/1", favicon_url: "/sites/1/favicon" }],
    modules: { navigation: { workspace: [{ label: "Notes", icon: "i-tabler-note", url: "/modules/notes" }], admin: [{ label: "Audit", icon: "i-tabler-shield", url: "/modules/audit" }], site: [] }, data: {}, active: [], scripts: [], styles: [] },
    ...extra,
});

async function render(props) {
    inertia.usePage().props = props;
    inertia.usePage().url = props.currentUrl ?? "/";
    const app = createSSRApp({ render: () => h(Layout, null, { default: () => h("p", { id: "page-content" }, "Page body") }) });
    app.use(ui);
    registerModuleComponents(app);

    return renderToString(app);
}

test("the page sits under a two-row top bar, with no sidebar", async () => {
    const html = await render(signedIn());

    assert.match(html, /perysee-topbar/);
    assert.match(html, /perysee-sections/);
    assert.doesNotMatch(html, /perysee-sidebar|UDashboardSidebar/);
    assert.match(html, /<main[^>]*id="main"[^>]*>.*<p id="page-content">Page body<\/p>/s, "the page is the content of the main landmark");
    assert.ok(html.indexOf("perysee-topbar") < html.indexOf("<main"), "the bar comes first");
});

test("no link of the application carries a protocol, so every click stays an Inertia visit", async () => {
    const html = await render(signedIn());
    const hrefs = [...html.matchAll(/<a\b[^>]*\bhref="([^"]*)"/g)].map((match) => match[1]);

    assert.ok(hrefs.length > 3, `expected the bar links to be rendered, found ${hrefs.length}`);
    const external = hrefs.filter((href) => /^[a-z][a-z0-9+.-]*:/i.test(href));
    assert.deepEqual(external, [], "the documentation and the repository sit in the avatar menu, which is closed here");
});

test("the workspace row lists Sites and the modules of the workspace, and no settings: they open from the avatar menu", async () => {
    const html = await render(signedIn());
    const row = html.slice(html.indexOf("perysee-sections"));

    assert.match(row, /aria-current="page"[^>]*href="\/dashboard"|href="\/dashboard"[^>]*aria-current="page"/);
    assert.match(row, /href="\/sites"/);
    assert.match(row, /href="\/modules\/notes"/);
    assert.doesNotMatch(row, /href="\/settings|>Settings<|href="\/modules\/audit"/);
});

test("a settings page sits beside the side menu of every setting, the page you are on marked", async () => {
    const links = { ...signedIn().links, "settings.data": "/settings/data", "settings.mail": "/settings/mail", "account.security": "/account/security", "health.audit": "/health/audit" };
    const html = await render(signedIn({ screen: "settings.mail", links }));
    const menu = html.slice(html.indexOf("settings-nav"), html.indexOf("settings-page"));

    assert.match(menu, /your account/);
    assert.match(menu, /Data &amp; storage/);
    assert.match(menu, /aria-current="page"[^>]*href="\/settings\/mail"|href="\/settings\/mail"[^>]*aria-current="page"/);
    assert.match(menu, /href="\/modules\/audit"/, "the admin pages of modules sit with Modules");
    assert.match(html, /settings-page[^>]*>[\s\S]*Page body/);
});

test("the bar shows the white label name and members do not get the administration entries", async () => {
    const html = await render(signedIn({ auth: { id: 2, name: "Bo", email: "bo@example.test", is_admin: false }, branding: { name: "Acme Analytics", logo: null, accent: null } }));

    assert.match(html, />Acme Analytics</);
    assert.doesNotMatch(html, /Instance health|href="\/settings\/modules"|>Settings</);
});

test("a visitor who is not signed in gets the plain sign-in shell, not the bar", async () => {
    const html = await render({ ...signedIn({ screen: "auth.login" }), auth: null, modules: { navigation: { workspace: [], admin: [], site: [] }, data: {}, active: [], scripts: [], styles: [] } });

    assert.match(html, /auth-shell/);
    assert.doesNotMatch(html, /perysee-topbar|perysee-sections/);
});

const inSite = () =>
    signedIn({
        screen: "sites.show",
        currentUrl: "/sites/1",
        website: { id: 1, name: "Acme", domain: "acme.test" },
        canUpdate: true,
        siteLinks: Object.fromEntries(["show", "overview", "pages", "sources", "campaigns", "devices", "countries", "sessions", "events", "funnels", "goals", "journeys", "realtime", "tracking", "edit", "favicon"].map((key) => [key, `/sites/1${key === "show" ? "" : `/${key}`}`])),
    });

test("inside a site the second row has the report menus, Live and the manage menu", async () => {
    const row = (await render(inSite())).split("perysee-sections")[1];

    for (const label of ["Traffic", "Audience", "Behavior"]) assert.ok(row.includes(`>${label}<`), `missing the ${label} menu`);
    assert.match(row, /href="\/sites\/1\/realtime"[^>]*>(?:(?!<\/a>).)*Live/s, "Live links to the recent activity");
    assert.match(row, />Manage</);
    assert.doesNotMatch(row, />Sites</, "the workspace entries give way to the site's own");
    assert.match(row, /<a[^>]*href="\/sites\/1"[^>]*>(?:(?!<\/a>).)*Home/s, "Home is the first entry, the address of the site");
    assert.ok(row.indexOf(">Home<") < row.indexOf(">Traffic<"), "and it comes before the report menus");
});

test("a module report sits beside Live and a module that manages the site sits in Manage; the rest stay under Modules", async () => {
    const props = inSite();
    props.modules = {
        ...props.modules,
        navigation: {
            ...props.modules.navigation,
            site: [
                { label: "Sales", icon: "i-tabler-shopping-cart", url: "/m/sales", place: "reports" },
                { label: "Alerts", icon: "i-tabler-bell", url: "/m/alerts", place: "manage" },
                { label: "Notes", icon: "i-tabler-note", url: "/m/notes" },
            ],
        },
    };
    const row = (await render(props)).split("perysee-sections")[1];

    assert.match(row, /<a[^>]*href="\/m\/sales"[^>]*>(?:(?!<\/a>).)*Sales/s, "the report is a link of the row");
    assert.ok(row.indexOf(">Live<") < row.indexOf("/m/sales"), "after Live");
    assert.doesNotMatch(row, /href="\/m\/alerts"/, "a manage entry is inside the Manage menu, not in the row");
    assert.match(row, />Modules</, "an entry without a place keeps the Modules menu");
});

test("the command palette has a single entry point, the search button of the bar", async () => {
    const html = await render(signedIn());

    assert.equal((html.match(/aria-keyshortcuts="Meta\+K Control\+K"/g) ?? []).length, 1);
});

test("inside a site, the site switcher follows the logo and names the site and its domain", async () => {
    const html = await render(inSite());
    const bar = html.slice(html.indexOf("perysee-topbar"), html.indexOf("perysee-sections"));

    assert.match(bar, /aria-label="Switch site, current: Acme"/, "the switcher names the current site");
    assert.match(bar, /acme\.test/);
    assert.ok(bar.indexOf("Switch site") < bar.indexOf("Search"), "the switcher comes before the search");
});

const topbar = (html) => html.match(/<[a-z]+[^>]*perysee-topbar.*?<main/s)[0];

test("the first row holds identity, search, health and the account, and nothing else", async () => {
    const bar = topbar(await render(signedIn({ consolidatedAt: "2026-11-09T08:17:00+00:00" })));

    assert.match(bar, /Search or jump to/);
    assert.doesNotMatch(bar, /github|docs\.example|Switch (to|color)|consolidated/i, "theme, repository, documentation and dates live in the avatar menu or on their page");
});

test("outside a site the workspace is named after the person, without a site switcher", async () => {
    const bar = topbar(await render(signedIn()));

    assert.match(bar, />Ada&#39;s workspace</);
    assert.doesNotMatch(bar, /Switch site/);
});

test("administrators see a health badge only when the instance needs attention, and it counts the issues", async () => {
    assert.match(topbar(await render(signedIn({ adminAttention: true, adminIssues: 1 }))), /href="\/health"[^>]*>(?:(?!<\/a>).)*1 issue</s);
    assert.match(topbar(await render(signedIn({ adminAttention: true, adminIssues: 2 }))), /2 issues</);
    assert.doesNotMatch(topbar(await render(signedIn({ adminAttention: false, adminIssues: 0 }))), /issue/);
    assert.doesNotMatch(
        topbar(await render(signedIn({ adminAttention: true, adminIssues: 1, auth: { id: 2, name: "Bo", email: "bo@example.test", is_admin: false } }))),
        /issue/,
    );
});

test("administrators see an update badge: to Updates for a new Perysee, to Modules for module updates only", async () => {
    const links = { ...signedIn().links, "settings.updates": "/settings/updates" };
    const core = topbar(await render(signedIn({ links, adminUpdates: { core: "0.22.1", modules: 2 } })));
    const badge = (html) => html.match(/<a[^>]*update-badge[^>]*>/)?.[0] ?? "";
    assert.match(badge(core), /href="\/settings\/updates"/);
    assert.match(badge(core), /title="Perysee 0\.22\.1 and 2 module updates available"/);
    assert.match(core, /update-badge(?:(?!<\/a>).)*Update available</s);
    const modules = topbar(await render(signedIn({ links, adminUpdates: { core: null, modules: 1 } })));
    assert.match(badge(modules), /href="\/settings\/modules"/);
    assert.match(badge(modules), /title="1 module update available"/);
    assert.doesNotMatch(topbar(await render(signedIn({ links, adminUpdates: { core: null, modules: 0 } }))), /Update available/);
    assert.doesNotMatch(
        topbar(await render(signedIn({ links, adminUpdates: { core: "0.22.1", modules: 0 }, auth: { id: 2, name: "Bo", email: "bo@example.test", is_admin: false } }))),
        /Update available/,
    );
});

test("the account is a round button with the initials of the person", async () => {
    assert.match(topbar(await render(signedIn())), /aria-label="Account menu"[^>]*>\s*A\s*</);
    assert.match(topbar(await render(signedIn({ auth: { id: 1, name: "Alex Martin", email: "a@example.test", is_admin: true } }))), />\s*AM\s*</);
});

test("inside a site the switcher shows the first letter of the site on a square, then its name and domain", async () => {
    const bar = topbar(await render(inSite()));

    assert.match(bar, /class="site-av"[^>]*>A</);
    assert.match(bar, /<strong>Acme<\/strong><small>acme\.test<\/small>/);
});

test("the home of a site puts the period in the second row, thirty days pressed unless the address says otherwise", async () => {
    const html = await render({ ...inSite(), screen: "sites.home", currentUrl: "/sites/1" });
    const row = html.split("perysee-sections")[1];

    assert.match(row, /class="period-seg"/);
    assert.match(row, /aria-pressed="false"[^>]*>7 days</);
    assert.match(row, /aria-pressed="true"[^>]*>30 days</);
});

test("the period control belongs to the site home alone", async () => {
    assert.doesNotMatch(await render(inSite()), /period-seg/);
    assert.doesNotMatch(await render(signedIn()), /period-seg/);
});
