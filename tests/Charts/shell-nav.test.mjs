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
import { paletteShortcut, periodSummary, presetOf, railSections, sidebarGroups } from "../../resources/js/shell-nav.mjs";

const href = (key) => `/sites/1/${key}`;

test("the sidebar lists the groups of a site in order", () => {
    const groups = sidebarGroups({
        home: { to: "/sites/1", active: true },
        href,
        active: (key) => key === "sources",
        manage: [{ label: "Sharing", to: "/sites/1/sharing" }],
    });
    assert.deepEqual(groups.map((group) => group.label), ["Overview", "Reports", "Audience", "Behaviour", "Email", "Manage"]);
    assert.deepEqual(groups[0].items.map((item) => item.label), ["Home", "Recent activity"]);
    assert.deepEqual(groups[1].items.map((item) => item.label), ["Traffic", "Pages", "Sources", "Campaigns"]);
    assert.deepEqual(groups[2].items.map((item) => item.label), ["Countries", "Devices", "Sessions"]);
    assert.equal(groups[0].items[1].live, true);
});

test("a report without an address is left out, and so is an empty group", () => {
    const groups = sidebarGroups({ home: null, href: (key) => (key === "sources" ? "/s" : null), active: () => false });
    assert.deepEqual(groups.map((group) => group.label), ["Reports"]);
});

test("module entries join the group of their place, reports and menus of modules under Business", () => {
    const groups = sidebarGroups({ home: null, href: () => null, active: () => false, modules: { behavior: [{ label: "Forms", to: "/forms" }], reports: [{ label: "Sales", to: "/sales" }] }, menu: [{ label: "Assistant", to: "/a" }] });
    assert.deepEqual(groups.map((group) => group.label), ["Behaviour", "Business"]);
    assert.deepEqual(groups[1].items.map((item) => item.label), ["Sales", "Assistant"]);
});

test("the rail holds one button per section, the one of the page you are on marked", () => {
    const groups = sidebarGroups({ home: { to: "/sites/1", active: false }, href, active: (key) => key === "devices", manage: [{ label: "Team", to: "/t", flag: "[!]" }] });
    const sections = railSections(groups);

    assert.deepEqual(sections.map((section) => section.key), ["home", "analytics", "behaviour", "email", "manage"]);
    assert.deepEqual(sections[1].groups.map((group) => group.label), ["Reports", "Audience"]);
    assert.deepEqual(sections.filter((section) => section.active).map((section) => section.key), ["analytics"]);
    assert.deepEqual(sections.filter((section) => section.flag).map((section) => section.key), ["manage"]);
    assert.equal(sections.at(-1).bottom, true, "managing the site sits at the foot of the rail");
});

test("outside a site the rail has the workspace alone", () => {
    assert.deepEqual(railSections([{ key: "workspace", label: "Workspace", items: [{ label: "Sites", to: "/d", active: true }] }]).map((section) => section.key), ["workspace"]);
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
