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

// One empty state for the whole workspace: on its own it is a panel with what to do next; inside a card or a table it
// takes no frame of its own, so it never draws a box inside a box.
let server;
let EmptyState;
let inertia;
let ui;

before(async () => {
    server = await createRenderServer();
    EmptyState = (await server.ssrLoadModule("/resources/js/Components/EmptyState.vue")).default;
    inertia = await server.ssrLoadModule("/tests/Charts/fixtures/inertia.mjs");
    ui = (await server.ssrLoadModule("@nuxt/ui/vue-plugin")).default;
});

after(async () => {
    await server?.close();
});

async function render(props, siteLinks = {}) {
    inertia.usePage().props = { siteLinks };
    const app = createSSRApp({ render: () => h(EmptyState, props) });
    app.use(ui);
    return renderToString(app);
}

const rootClass = (html) => html.match(/^<div[^>]*class="([^"]*)"/)?.[1] ?? "";

test("on its own, the empty state is a panel with its action", async () => {
    const html = await render({ title: "Your first goal", description: "Pick a page.", actions: [{ label: "Create goal" }] });
    assert.match(rootClass(html), /brand-panel/);
    assert.doesNotMatch(rootClass(html), /\bring\b/, "no outline around the panel");
    assert.match(html, /Your first goal/);
    assert.match(html, /Create goal/);
});

test("inside a card or a table, it draws no frame and no background", async () => {
    const html = await render({ title: "No data for this selection", inset: true });
    const classes = rootClass(html);
    assert.doesNotMatch(classes, /\bring\b|brand-panel|bg-/, classes);
});

test("a site's empty report offers the tracking setup unless the page gives its own actions", async () => {
    const withLink = await render({ title: "No data", inset: true }, { tracking: "/sites/4/tracking" });
    assert.match(withLink, /Tracking setup/);
    assert.match(withLink, /href="\/sites\/4\/tracking"/);

    const own = await render({ title: "No funnel", actions: [{ label: "Create funnel" }] }, { tracking: "/sites/4/tracking" });
    assert.match(own, /Create funnel/);
    assert.doesNotMatch(own, /Tracking setup/);

    const none = await render({ title: "No module installed", actions: [] }, { tracking: "/sites/4/tracking" });
    assert.doesNotMatch(none, /Tracking setup|<button|<a /);
});
