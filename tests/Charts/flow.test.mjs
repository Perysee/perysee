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

import { test } from "node:test";
import assert from "node:assert/strict";
import { flowLabel, flowLayout } from "../../resources/js/charts/flow.mjs";

const report = {
    entries: 100,
    nodes: [
        { name: "root", label: "/", depth: 0, value: 100, kind: "step" },
        { name: "a", label: "/product", depth: 1, value: 80, kind: "step" },
        { name: "x", label: "Exited", depth: 1, value: 20, kind: "exit" },
        { name: "b", label: "Event: download_core", depth: 2, value: 30, kind: "step" },
        { name: "y", label: "Exited", depth: 2, value: 50, kind: "exit" },
    ],
    links: [
        { source: "root", target: "a", value: 80 },
        { source: "root", target: "x", value: 20 },
        { source: "a", target: "b", value: 30 },
        { source: "a", target: "y", value: 50 },
    ],
};

test("a column per depth, steps above the ways out, each as tall as its sessions", () => {
    const layout = flowLayout(report, { width: 900, height: 400 });
    const node = Object.fromEntries(layout.nodes.map((item) => [item.name, item]));

    assert.equal(layout.columns, 3);
    assert.equal(node.root.x, 0);
    assert.equal(node.a.x, 300);
    assert.ok(node.a.y < node.x.y, "the step sits above the way out");
    assert.ok(node.a.h > node.x.h * 3.9 && node.a.h < node.x.h * 4.1, "four times the sessions, four times the height");
    assert.equal(node.a.share, 80);
});

test("a ribbon leaves every node towards each of its next ones and says whether it leaves", () => {
    const layout = flowLayout(report, { width: 900, height: 400 });

    assert.equal(layout.ribbons.length, 4);
    assert.equal(layout.ribbons.filter((ribbon) => ribbon.leaves).length, 2);
    assert.ok(layout.ribbons.every((ribbon) => ribbon.path.startsWith("M") && ribbon.path.endsWith("Z")));
});

test("labels drop the word event and call the ways out Left", () => {
    assert.equal(flowLabel({ label: "Event: download_core", kind: "step" }), "download_core");
    assert.equal(flowLabel({ label: "Exited", kind: "exit" }), "Left");
    assert.equal(flowLabel({ label: "Abandoned", kind: "abandoned" }), "Left");
    assert.equal(flowLabel({ label: "In progress", kind: "pending" }), "In progress");
});
