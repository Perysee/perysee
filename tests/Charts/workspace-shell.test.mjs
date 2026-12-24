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

// The real layout, rendered with the real Nuxt UI components. It guards the sidebar and the one sheet, and that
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

const sidebar = (html) => html.match(/<nav[^>]*class="sidebar".*?<\/nav>/s)[0];

test("the page sits in one sheet beside a sidebar, with no top bar", async () => {
    const html = await render(signedIn());

    assert.match(html, /class="sidebar"/);
    assert.doesNotMatch(html, /perysee-topbar|perysee-sections/);
    assert.match(html, /<main[^>]*id="main"[^>]*class="sheet[^"]*"[^>]*>.*<p id="page-content">Page body<\/p>/s, "the page is the content of the main landmark");
    assert.ok(html.indexOf('class="sidebar"') < html.indexOf("<main"), "the sidebar comes first");
});

test("no link of the application carries a protocol, so every click stays an Inertia visit", async () => {
    const html = await render(signedIn());
    const hrefs = [...html.matchAll(/<a\b[^>]*\bhref="([^"]*)"/g)].map((match) => match[1]);

    assert.ok(hrefs.length > 3, `expected the sidebar links to be rendered, found ${hrefs.length}`);
    const external = hrefs.filter((href) => /^[a-z][a-z0-9+.-]*:/i.test(href));
    assert.deepEqual(external, [], "the documentation and the repository sit in the account menu, which is closed here");
});

test("outside a site the sidebar lists Sites and the modules of the workspace, and no settings page", async () => {
    const nav = sidebar(await render(signedIn()));

    assert.match(nav, /aria-current="page"[^>]*href="\/dashboard"|href="\/dashboard"[^>]*aria-current="page"/);
    assert.match(nav, /href="\/sites"/);
    assert.match(nav, /href="\/modules\/notes"/);
    assert.doesNotMatch(nav, /href="\/modules\/audit"|href="\/settings\/modules"/);
    assert.doesNotMatch(nav, /href="\/settings"/, "settings are reached from the account menu only");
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

test("the sidebar shows the white label name and members do not get the administration entries", async () => {
    const html = await render(signedIn({ auth: { id: 2, name: "Bo", email: "bo@example.test", is_admin: false }, branding: { name: "Acme Analytics", logo: null, accent: null } }));

    assert.match(html, />Acme Analytics</);
    assert.match(html, /<small>Member<\/small>/);
    assert.doesNotMatch(html, /Instance health|href="\/settings\/modules"|href="\/settings"/);
});

test("a visitor who is not signed in gets the plain sign-in shell, not the sidebar", async () => {
    const html = await render({ ...signedIn({ screen: "auth.login" }), auth: null, modules: { navigation: { workspace: [], admin: [], site: [] }, data: {}, active: [], scripts: [], styles: [] } });

    assert.match(html, /auth-shell/);
    assert.doesNotMatch(html, /class="sidebar"|class="sheet/);
});

const inSite = () =>
    signedIn({
        screen: "sites.show",
        currentUrl: "/sites/1",
        website: { id: 1, name: "Acme", domain: "acme.test" },
        canUpdate: true,
        siteLinks: Object.fromEntries(["show", "overview", "pages", "sources", "campaigns", "devices", "countries", "sessions", "events", "funnels", "goals", "journeys", "realtime", "tracking", "edit", "favicon"].map((key) => [key, `/sites/1${key === "show" ? "" : `/${key}`}`])),
    });

test("inside a site the sidebar has the reports of the design, in order, and the manage pages", async () => {
    const nav = sidebar(await render(inSite()));
    const at = (label) => nav.indexOf(`>${label}<`) > -1 ? nav.indexOf(`>${label}<`) : nav.indexOf(`${label}<span`);

    for (const label of ["Home", "Traffic", "Pages", "Sources", "Campaigns", "Countries", "Events", "Goals", "Funnels", "Journeys", "Recent activity"]) assert.ok(at(label) > -1, `missing ${label}`);
    assert.ok(at("Home") < at("Traffic") && at("Traffic") < at("Sources") && at("Countries") < at("Events") && at("Events") < at("Journeys"));
    for (const group of ["Reports", "Behaviour", "Manage"]) assert.ok(nav.includes(`>${group}<`), `missing the ${group} group`);
    assert.match(nav, /href="\/sites\/1\/realtime"/, "recent activity is reachable");
    assert.match(nav, /<a[^>]*href="\/sites\/1"[^>]*>(?:(?!<\/a>).)*Home/s, "Home is the address of the site");
    assert.doesNotMatch(nav, />All sites</, "the workspace entries give way to the site's own");
});

test("a module report sits in Business, a module that manages the site in Manage", async () => {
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
    const nav = sidebar(await render(props));

    assert.ok(nav.indexOf(">Business<") < nav.indexOf("/m/sales") && nav.indexOf("/m/sales") < nav.indexOf(">Manage<"), "the report is in Business");
    assert.ok(nav.indexOf(">Manage<") < nav.indexOf("/m/alerts"), "a manage entry is in Manage");
    assert.ok(nav.indexOf(">Business<") < nav.indexOf("/m/notes") && nav.indexOf("/m/notes") < nav.indexOf(">Manage<"), "an entry without a place is in Business");
});

test("the command palette has a single entry point, the search button of the sidebar, and the other module slots stay", async () => {
    const html = await render(signedIn());

    assert.equal((html.match(/aria-keyshortcuts="Meta\+K Control\+K"/g) ?? []).length, 1);
    assert.match(html, /<kbd[^>]*>Ctrl K<\/kbd>/, "the server renders the shortcut for other systems than macOS");
});

test("inside a site, the switcher names the site and shows its domain", async () => {
    const nav = sidebar(await render(inSite()));

    assert.match(nav, /aria-label="Switch site, current: Acme"/);
    assert.match(nav, /acme\.test/);
    assert.ok(nav.indexOf("Switch site") < nav.indexOf('class="sb-menu"'), "the switcher heads the menu");
});

test("outside a site the workspace is named after the person, without a site switcher", async () => {
    const nav = sidebar(await render(signedIn()));

    assert.match(nav, />Ada&#39;s workspace</);
    assert.doesNotMatch(nav, /Switch site/);
});

test("administrators see a health notice only when the instance needs attention, and it counts the issues", async () => {
    assert.match(sidebar(await render(signedIn({ adminAttention: true, adminIssues: 1 }))), /href="\/health"[^>]*>(?:(?!<\/a>).)*1 issue</s);
    assert.match(sidebar(await render(signedIn({ adminAttention: true, adminIssues: 2 }))), /2 issues</);
    assert.doesNotMatch(sidebar(await render(signedIn({ adminAttention: false, adminIssues: 0 }))), /issue/);
    assert.doesNotMatch(
        sidebar(await render(signedIn({ adminAttention: true, adminIssues: 1, auth: { id: 2, name: "Bo", email: "bo@example.test", is_admin: false } }))),
        /issue/,
    );
});

test("administrators see an update notice: to Updates for a new Perysee, to Modules for module updates only", async () => {
    const links = { ...signedIn().links, "settings.updates": "/settings/updates" };
    const core = sidebar(await render(signedIn({ links, adminUpdates: { core: "0.22.1", modules: 2 } })));
    const notice = (html) => html.match(/<a[^>]*is-update[^>]*>/)?.[0] ?? "";
    assert.match(notice(core), /href="\/settings\/updates"/);
    assert.match(notice(core), /title="Perysee 0\.22\.1 and 2 module updates available"/);
    assert.match(core, /is-update(?:(?!<\/a>).)*Update available</s);
    const modules = sidebar(await render(signedIn({ links, adminUpdates: { core: null, modules: 1 } })));
    assert.match(notice(modules), /href="\/settings\/modules"/);
    assert.match(notice(modules), /title="1 module update available"/);
    assert.doesNotMatch(sidebar(await render(signedIn({ links, adminUpdates: { core: null, modules: 0 } }))), /Update available/);
    assert.doesNotMatch(
        sidebar(await render(signedIn({ links, adminUpdates: { core: "0.22.1", modules: 0 }, auth: { id: 2, name: "Bo", email: "bo@example.test", is_admin: false } }))),
        /Update available/,
    );
});

test("the rail ends with the theme and the account, which names the person and their role", async () => {
    const nav = sidebar(await render(signedIn()));

    assert.match(nav, /<strong>Ada<\/strong><small>Administrator<\/small>/);
    assert.ok(nav.indexOf('class="sb-rail"') < nav.indexOf('aria-label="Switch to dark mode"'));
    assert.ok(nav.indexOf("perysee-brand") < nav.indexOf('class="sb-rail"'), "the logo is at the top left, over both columns");
});

test("inside a site the rail has one button per section, and only the section of the page is open", async () => {
    const nav = sidebar(await render(inSite()));

    assert.match(nav, /<button[^>]*aria-label="Analytics"[^>]*aria-pressed="true"/);
    assert.match(nav, /<button[^>]*aria-label="Behaviour"[^>]*aria-pressed="false"/);
    assert.match(nav, /<div class="sb-section" data-section="behaviour" style="display:none;"/);
    assert.doesNotMatch(nav, /data-section="analytics" style="display:none/);
});
