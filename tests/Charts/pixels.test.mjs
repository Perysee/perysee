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
import { pixelAddress, pixelCode } from "../../resources/js/pixels.mjs";
import { manageItems } from "../../resources/js/top-nav.mjs";

const pixel = { token: "dRru9cmjTHviWtFZ8WTnUAXY3J3w4kp6", purpose: "email" };

test("the code of a pixel is a one-pixel image at the address of the instance", () => {
    assert.equal(pixelAddress("https://stats.example/", pixel), "https://stats.example/p/dRru9cmjTHviWtFZ8WTnUAXY3J3w4kp6.gif");
    assert.equal(pixelCode("https://stats.example", pixel), '<img src="https://stats.example/p/dRru9cmjTHviWtFZ8WTnUAXY3J3w4kp6.gif" width="1" height="1" alt="" style="border:0">');
});

test("a page pixel is the fallback of the snippet, inside noscript", () => {
    assert.match(pixelCode("https://stats.example", { ...pixel, purpose: "page" }), /^<noscript><img src="[^"]+" width="1" height="1" alt="" style="border:0"><\/noscript>$/);
    assert.doesNotMatch(pixelCode("https://stats.example", { ...pixel, purpose: "other" }), /noscript/);
});

test("the manage menu offers the pixels to those who see the setup", () => {
    const siteLinks = { tracking: "/sites/1/tracking", pixels: "/sites/1/pixels", sharing: "/sites/1/sharing", team: "/sites/1/team", edit: "/sites/1/edit" };
    const entry = manageItems({ siteLinks, screen: "sites.pixels" }).find((item) => item.label === "Pixels");
    assert.deepEqual([entry.to, entry.active], ["/sites/1/pixels", true]);
    assert.equal(manageItems({ siteLinks: { ...siteLinks, pixels: null }, screen: "x" }).some((item) => item.label === "Pixels"), false);
    assert.equal(manageItems({ siteLinks, screen: "x", canSeeSetup: false }).some((item) => item.label === "Pixels"), false);
});
