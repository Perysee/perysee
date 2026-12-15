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
import { accentCss, pageTitle } from "../../resources/js/branding.mjs";

test("no accent means no override, so the Perysee theme stays untouched", () => {
    assert.equal(accentCss(null), "");
    assert.equal(accentCss(undefined), "");
});

test("an accent overrides the primary and action colors in both color modes", () => {
    const css = accentCss("#12ab34");

    assert.match(css, /:root\{[^}]*--ui-primary:#12ab34;/);
    assert.match(css, /:root\{[^}]*--brand-action:#12ab34;/);
    assert.match(css, /\.dark\{[^}]*--ui-primary:#[0-9A-F]{6};/);
    assert.match(css, /\.dark\{[^}]*--brand-action:#12ab34;/);
});

test("anything that is not a six digit hex color is ignored, so a value can never inject styles", () => {
    for (const value of ["red", "#fff", "#12ab34; background:url(x)", "#12ab34}", "url(x)", 12, {}]) {
        assert.equal(accentCss(value), "", String(value));
    }
});

test("page titles carry the instance name", () => {
    assert.equal(pageTitle("Dashboard", "Acme Analytics"), "Dashboard · Acme Analytics");
    assert.equal(pageTitle("", "Acme Analytics"), "Acme Analytics");
    assert.equal(pageTitle("Dashboard", undefined), "Dashboard · Perysee");
});

test("every page title of the workspace ends with the blue point, and no screen wears a coloured band", async () => {
    const { readFileSync } = await import("node:fs");
    const css = readFileSync(new URL("../../resources/css/app.css", import.meta.url), "utf8");

    assert.match(css, /\.perysee-content h1::after\s*\{[^}]*content:\s*"\."[^}]*color:\s*var\(--ui-primary\)/);
    assert.doesNotMatch(css, /brand-hero|\.share-band/, "the band of the previous design is gone");
});

test("a brand favicon replaces the Perysee icon, and anything unsafe keeps it", async () => {
    const { faviconHref } = await import("../../resources/js/branding.mjs");
    assert.equal(faviconHref({ favicon: "/modules/white-label/favicon?v=2" }, "/favicon.svg?v=5"), "/modules/white-label/favicon?v=2");
    assert.equal(faviconHref({ favicon: "https://cdn.example.com/icon.png" }, "/favicon.svg?v=5"), "https://cdn.example.com/icon.png");
    assert.equal(faviconHref({ favicon: "javascript:alert(1)" }, "/favicon.svg?v=5"), "/favicon.svg?v=5");
    assert.equal(faviconHref(null, "/favicon.svg?v=5"), "/favicon.svg?v=5");
});

