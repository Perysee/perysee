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

// The first-site guide shows the instructions of the platform of the site: the snippet for HTML, the plugin with the
// address of the instance and the site identifier for WordPress and PrestaShop, and the Sales option for WooCommerce.
let server;
let inertia;
let Page;
let ui;

before(async () => {
    globalThis.location = new URL("http://localhost/sites/1/onboarding");
    server = await createRenderServer();
    inertia = await server.ssrLoadModule("/tests/Charts/fixtures/inertia.mjs");
    Page = (await server.ssrLoadModule("/resources/js/Components/SiteOnboardingPage.vue")).default;
    ui = (await server.ssrLoadModule("@nuxt/ui/vue-plugin")).default;
});

after(async () => {
    await server?.close();
});

const snippet = '<script defer src="https://stats.example.test/lueur.js" data-site="ps_abc123"></script>';
const props = (extra = {}) => ({
    website: { id: 1, name: "Acme", domain: "acme.test", public_id: "ps_abc123", consent_required: false },
    siteLinks: { show: "/sites/1", goals: "/sites/1/goals", verify: "/sites/1/tracking/verify", edit: "/sites/1/edit" },
    snippet,
    collectorRoot: "https://stats.example.test",
    guides: { wordpress: "/integrations/wordpress", prestashop: "/integrations/prestashop" },
    platform: null,
    received: false,
    statusUrl: "/api/sites/1/onboarding/status",
    ...extra,
});

async function render(pageProps) {
    inertia.usePage().props = { docsUrl: "https://docs.example.test", ...pageProps };
    const app = createSSRApp({ render: () => h(Page, pageProps) });
    app.use(ui);

    return renderToString(app);
}

const text = (html) => html.replace(/<[^>]+>/g, " ").replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&quot;/g, '"').replace(/&#39;/g, "'").replace(/\s+/g, " ");

test("an HTML site gets the snippet to paste, and every step can be left for later", async () => {
    const html = await render(props());

    assert.match(html, /data-platform="html"/);
    assert.ok(text(html).includes('data-site="ps_abc123"'), "the snippet of the site");
    assert.match(text(html), /I'll do it later/);
    assert.match(html, /href="\/sites\/1"/);
});

test("a WordPress site gets the plugin, the address of the instance and the site identifier", async () => {
    const html = await render(props({ platform: { name: "wordpress", version: "1.4.0" } }));

    assert.match(html, /data-platform="wordpress"/);
    assert.match(html, /href="https:\/\/docs\.example\.test\/integrations\/wordpress"/);
    assert.match(text(html), /https:\/\/stats\.example\.test/);
    assert.match(text(html), /ps_abc123/);
    assert.match(text(html), /Plugins, Add New, Upload Plugin/);
    assert.doesNotMatch(html, /data-sales/);
});

test("a WooCommerce shop is also told to turn on the Sales option", async () => {
    const html = await render(props({ platform: { name: "wordpress", version: "1.4.0", woocommerce: true } }));

    assert.match(html, /data-platform="woocommerce"/);
    assert.match(html, /data-sales/);
    assert.match(text(html), /turn on the Sales option/);
    assert.match(html, /integrations\/wordpress/);
});

test("a PrestaShop shop gets the module and its guide", async () => {
    const html = await render(props({ platform: { name: "prestashop", version: "1.1.0" } }));

    assert.match(html, /data-platform="prestashop"/);
    assert.match(html, /href="https:\/\/docs\.example\.test\/integrations\/prestashop"/);
    assert.match(text(html), /Module Manager, Upload a module/);
    assert.match(text(html), /ps_abc123/);
});
