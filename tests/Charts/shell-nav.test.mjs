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
import { paletteShortcut, periodSummary, presetOf, sidebarGroups } from "../../resources/js/shell-nav.mjs";

const href = (key) => `/sites/1/${key}`;

test("the sidebar lists the reports of the design in order, then Email, Live and Manage", () => {
    const groups = sidebarGroups({
        home: { to: "/sites/1", active: true },
        href,
        active: (key) => key === "sources",
        manage: [{ label: "Sharing", to: "/sites/1/sharing" }],
    });
    assert.deepEqual(groups.map((group) => group.label), ["Reports", "Behaviour", "Email", "Live", "Manage"]);
    assert.deepEqual(groups[0].items.map((item) => item.label), ["Home", "Traffic", "Pages", "Sources", "Campaigns", "Countries", "Devices", "Sessions"]);
    assert.deepEqual(groups[1].items.map((item) => item.label), ["Events", "Goals", "Funnels", "Journeys"]);
    assert.equal(groups[0].items.find((item) => item.active && item.key !== "home").key, "sources");
    assert.equal(groups[3].items[0].live, true);
});

test("a report without an address is left out, and so is an empty group", () => {
    const groups = sidebarGroups({ home: null, href: (key) => (key === "sources" ? "/s" : null), active: () => false });
    assert.deepEqual(groups.map((group) => group.label), ["Reports"]);
    assert.deepEqual(groups[0].items.map((item) => item.label), ["Sources"]);
});

test("module entries join the group of their place", () => {
    const groups = sidebarGroups({ home: null, href: () => null, active: () => false, modules: { behavior: [{ label: "Sales", to: "/sales" }] }, menu: [{ label: "Assistant", to: "/a" }] });
    assert.deepEqual(groups.map((group) => group.label), ["Behaviour", "Modules"]);
});

test("the palette shortcut reads Command K on a Mac and Ctrl K elsewhere", () => {
    assert.equal(paletteShortcut("MacIntel"), "⌘ K");
    assert.equal(paletteShortcut("iPhone"), "⌘ K");
    assert.equal(paletteShortcut("Linux x86_64"), "Ctrl K");
    assert.equal(paletteShortcut("Win32"), "Ctrl K");
});

test("the header says the dates and what they are compared with", () => {
    const period = { from: "2026-11-23", to: "2026-12-22" };
    assert.equal(periodSummary(period, true), "Nov 23 to Dec 22, vs previous 30 days");
    assert.equal(periodSummary(period, false), "Nov 23 to Dec 22");
    assert.equal(periodSummary({ from: "2026-12-22", to: "2026-12-22" }, true), "Dec 22, vs previous day");
});

test("a range that ends today and has a preset length is that preset", () => {
    assert.equal(presetOf({ from: "2026-11-23", to: "2026-12-22" }, "2026-12-22"), "30d");
    assert.equal(presetOf({ from: "2026-12-16", to: "2026-12-22" }, "2026-12-22"), "7d");
    assert.equal(presetOf({ from: "2026-12-22", to: "2026-12-22" }, "2026-12-22"), "today");
    assert.equal(presetOf({ from: "2026-12-10", to: "2026-12-20" }, "2026-12-22"), null);
});
