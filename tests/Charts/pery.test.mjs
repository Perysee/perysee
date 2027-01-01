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
import { existsSync } from "node:fs";
import { createSSRApp, h } from "vue";
import { renderToString } from "vue/server-renderer";
import { createRenderServer } from "./fixtures/render-server.mjs";

// Péry is decoration of the stock identity: silent for screen readers, absent from a white label.
let server;
let Pery;
let inertia;

before(async () => {
    server = await createRenderServer();
    inertia = await server.ssrLoadModule("/tests/Charts/fixtures/inertia.mjs");
    Pery = (await server.ssrLoadModule("/resources/js/Components/ui/Pery.vue")).default;
});

after(async () => {
    await server?.close();
});

async function render(props, branding) {
    inertia.usePage().props = { branding };

    return renderToString(createSSRApp({ render: () => h(Pery, props) }));
}

test("he is a loop hidden from screen readers, with a still for less motion", async () => {
    const html = await render({ pose: "asleep", size: 104 }, { name: "Perysee", logo: null });
    assert.match(html, /<picture[^>]*aria-hidden="true"/);
    assert.match(html, /<source media="\(prefers-reduced-motion: reduce\)" srcset="\/pery\/asleep-still\.webp"/);
    assert.match(html, /src="\/pery\/asleep\.webp" alt="" width="104" height="104"/);
});

test("small, he has a drawing of his own, and can stay still", async () => {
    assert.match(await render({ pose: "thinking", size: 36 }, null), /src="\/pery\/thinking-small\.webp"/);
    const still = await render({ pose: "awake", size: 22, still: true }, null);
    assert.match(still, /src="\/pery\/awake-small-still\.webp"/);
    assert.doesNotMatch(still, /<source/);
});

test("every file the interface and the assistant ask for is there", () => {
    for (const name of ["awake", "listening", "answering", "asleep", "happy", "surprised", "awake-small", "thinking-small", "reading-small", "answering-small"]) {
        for (const kind of ["", "-still"]) assert.ok(existsSync(`public/pery/${name}${kind}.webp`), name + kind);
    }
});

test("a white label never shows him, renamed or with its own logo", async () => {
    assert.doesNotMatch(await render({ pose: "happy" }, { name: "Agency", logo: null }), /<img/);
    assert.doesNotMatch(await render({ pose: "happy" }, { name: "Perysee", logo: "/agency.svg" }), /<img/);
});

test("what stands in for him is shown on a white label only", async () => {
    const slot = (branding) => {
        inertia.usePage().props = { branding };

        return renderToString(createSSRApp({ render: () => h(Pery, { pose: "reading" }, { default: () => h("i", "icon") }) }));
    };
    assert.match(await slot({ name: "Agency", logo: null }), /<i>icon<\/i>/);
    assert.doesNotMatch(await slot({ name: "Perysee", logo: null }), /<i>icon/);
});

test("he names the poses an older Core did not have, for the modules that draw him", () => {
    assert.ok(Pery.poses.includes("answering"));
});
