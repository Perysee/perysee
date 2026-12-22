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

import assert from "node:assert/strict";
import { test, before, after } from "node:test";
import { createSSRApp, h } from "vue";
import { renderToString } from "vue/server-renderer";
import { createRenderServer } from "./fixtures/render-server.mjs";

let server;
before(async () => {
    server = await createRenderServer();
});
after(async () => {
    await server?.close();
});

const html = async (name, props) => {
    const component = (await server.ssrLoadModule(`/resources/js/Components/ui/${name}.vue`)).default;
    return renderToString(createSSRApp({ render: () => h(component, props) }));
};

const steps = [
    { label: "Home", count: 1203 },
    { label: "Product", count: 1005 },
    { label: "Core downloaded", count: 356 },
];

test("the funnel writes each step, the share that continues and the sessions that leave", async () => {
    const out = await html("FunnelChart", { steps });

    assert.match(out, /1\. Home/);
    assert.match(out, /1,203/);
    assert.match(out, /84\u00a0% continue/);
    assert.match(out, /198 leave/);
    assert.match(out, /649 leave/);
    assert.equal((out.match(/class="fb-hatch"/g) ?? []).length, 2);
});

test("the dot plot says the rate and where it stands against the average, not by colour alone", async () => {
    const out = await html("DotPlot", { average: 30, rows: [{ key: "a", label: "Search", entries: 375, rate: 29 }, { key: "b", label: "Email", entries: 67, rate: 37 }, { key: "c", label: "Tablet", entries: 31, rate: 10 }] });

    assert.match(out, /is-flat/);
    assert.match(out, /is-up/);
    assert.match(out, /is-down/);
    assert.match(out, /\+7\.0 points against the average/);
    assert.match(out, /37(&nbsp;| )%/);
});

test("the card split gives each part its share and hatches what is lost", async () => {
    const out = await html("WorthSplit", { chart: { type: "split", series: [{ key: "kept", label: "Downloaded", value: 356 }, { key: "lost", label: "Left", value: 649 }] } });

    assert.match(out, /is-lost/);
    assert.match(out, /356/);
    assert.match(out, /649/);
    assert.match(out, /Downloaded: 356, Left: 649/);
});

test("the daily rate draws a stepped line and the ticks of its scale", async () => {
    const out = await html("RateSteps", { average: 30, series: [{ date: "2026-11-23", rate: 20 }, { date: "2026-11-24", rate: 35 }, { date: "2026-12-22", rate: 28 }] });

    assert.match(out, /class="rs-line"/);
    assert.match(out, /40\u00a0%/);
    assert.match(out, /rs-average/);
});
