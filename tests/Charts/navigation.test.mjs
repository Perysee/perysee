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
import {
    sectionGroups,
    sectionList,
    groupedItems,
    limitSites,
} from "../../resources/js/navigation.mjs";

test("every site section appears exactly once, in its group", () => {
    assert.deepEqual(
        sectionList.map(({ key }) => key),
        [
            "overview", "pages", "sources", "campaigns",
            "devices", "countries", "sessions",
            "events", "funnels", "goals", "broken-links", "errors", "performance", "reading", "crawlers", "journeys",
            "emails", "email-links",
            "realtime",
        ],
    );
    assert.deepEqual(
        sectionGroups.map(({ label }) => label),
        ["Traffic", "Audience", "Behavior", "Email", "Live"],
    );
});

test("grouped items interleave a heading before each group", () => {
    const items = groupedItems(({ key, label }) => ({ key, label }));
    assert.deepEqual(items[0], { label: "Traffic", type: "label" });
    assert.equal(items[1].key, "overview");
    assert.equal(items.filter(({ type }) => type === "label").length, 5);
    assert.equal(items.length, 5 + sectionList.length);
});

test("site lists are capped but report how many are hidden", () => {
    const sites = Array.from({ length: 12 }, (_, id) => ({ id, name: `s${id}` }));
    assert.deepEqual(limitSites(sites, 8), { visible: sites.slice(0, 8), hidden: 4 });
    assert.deepEqual(limitSites(sites.slice(0, 3), 8), { visible: sites.slice(0, 3), hidden: 0 });
});
