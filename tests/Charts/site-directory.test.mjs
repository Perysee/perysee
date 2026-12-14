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
let Directory;
let ui;

before(async () => {
    server = await createRenderServer();
    inertia = await server.ssrLoadModule("/tests/Charts/fixtures/inertia.mjs");
    Directory = (await server.ssrLoadModule("/resources/js/Components/SiteDirectory.vue")).default;
    ui = (await server.ssrLoadModule("@nuxt/ui/vue-plugin")).default;
});

after(async () => {
    await server?.close();
});

const site = (id, name, extra = {}) => ({ id, name, domain: `${name.toLowerCase()}.test`, url: `/sites/${id}`, edit_url: `/sites/${id}/edit`, verify_url: `/sites/${id}/tracking/verify`, favicon_url: null, tracking_mode: "sessions", consent_required: true, can_update: true, is_demo: false, silent: false, pivot: { role: "owner" }, ...extra });
const props = (data, extra = {}) => ({ websites: { data, total: data.length, last_page: 1, current_page: 1, per_page: 20 }, search: "", ...extra });

async function render(pageProps) {
    inertia.usePage().props = { links: { "sites.index": "/sites", "sites.create": "/sites/create" } };
    const app = createSSRApp({ render: () => h(Directory, pageProps) });
    app.use(ui);

    return (await renderToString(app)).replace(/<!--.*?-->/g, "");
}

test("the head names the page, counts the sites and offers to add one", async () => {
    const html = await render(props([site(1, "Acme"), site(2, "Blog")]));

    assert.match(html, /<h1>All sites<\/h1>/);
    assert.match(html, /<p class="st-sub"><b>2<\/b> sites<\/p>/);
    assert.match(html, /<a[^>]*class="st-addbtn"[^>]*href="\/sites\/create"[^>]*>(?:(?!<\/a>).)*Add site/s);
});

test("a client of the portal reads Your sites, and the access column names the role in words", async () => {
    inertia.usePage().props = { links: { "sites.index": "/sites" }, auth: { portal: true } };
    const app = createSSRApp({ render: () => h(Directory, props([site(1, "Acme", { pivot: { role: "client" } })], { roleLabels: { client: "Client", owner: "Owner" } })) });
    app.use(ui);
    const html = (await renderToString(app)).replace(/<!--.*?-->/g, "");

    assert.match(html, /<h1>Your sites<\/h1>/);
    assert.match(html, /<span class="dir-tag">Client<\/span>/);
});

test("a site is its letter on a square, its name with the domain under it, never beside a badge glued to it", async () => {
    const html = await render(props([site(1, "Acme", { is_demo: true })]));

    assert.match(html, /<span class="st-av[^"]*"[^>]*>A<\/span>/);
    assert.match(html, /class="dir-name"[^>]*>Acme<\/a>(?:(?!<\/td>).)*<small class="dir-domain">acme\.test<\/small>/s);
    assert.match(html, /class="dir-tag is-demo"[^>]*>Demonstration data</);
});

test("measurement and access are plain, the role is a tag, and a silent site links to its check", async () => {
    const html = await render(props([site(1, "Acme", { silent: true, tracking_mode: "pageviews", consent_required: false, pivot: { role: "viewer" } })]));

    assert.match(html, /Pageviews/);
    assert.match(html, /Publisher assessed/);
    assert.match(html, /<span class="dir-tag">viewer<\/span>/);
    assert.match(html, /href="\/sites\/1\/tracking\/verify"[^>]*>(?:(?!<\/a>).)*Silent/s);
});

test("a person who cannot edit gets the way to open the site, one who can gets the settings", async () => {
    const html = await render(props([site(1, "Acme"), site(2, "Blog", { can_update: false })]));

    assert.match(html, /aria-label="Edit Acme"[^>]*href="\/sites\/1\/edit"|href="\/sites\/1\/edit"[^>]*aria-label="Edit Acme"/);
    assert.match(html, /aria-label="Open Blog"/);
});

test("without a site the page invites to add the first one, and a search without result says so", async () => {
    assert.match(await render(props([])), /Add your first site/);
    assert.match(await render(props([], { search: "zzz" })), /No matching sites/);
});
