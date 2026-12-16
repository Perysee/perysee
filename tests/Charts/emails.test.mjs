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
import { campaignLink, proxiedShare } from "../../resources/js/emails.mjs";
import { manageItems, siteMenus } from "../../resources/js/top-nav.mjs";
import { sectionGroups } from "../../resources/js/navigation.mjs";

test("a campaign link carries the UTM tags of an e-mail, and replaces those already there", () => {
    assert.equal(campaignLink("https://acme.example/sale", { campaign: "december" }), "https://acme.example/sale?utm_source=newsletter&utm_medium=email&utm_campaign=december");
    assert.equal(
        campaignLink("https://acme.example/sale?ref=x&utm_campaign=old#top", { campaign: " spring 2027 ", source: "brevo", content: "button" }),
        "https://acme.example/sale?ref=x&utm_campaign=spring+2027&utm_source=brevo&utm_medium=email&utm_content=button#top",
    );
    assert.equal(campaignLink("https://acme.example/?utm_content=a", { campaign: "x", content: "" }), "https://acme.example/?utm_source=newsletter&utm_medium=email&utm_campaign=x");
});

test("an address that is not a web page gives no link", () => {
    assert.equal(campaignLink("acme.example", { campaign: "x" }), null);
    assert.equal(campaignLink("javascript:alert(1)", { campaign: "x" }), null);
    assert.equal(campaignLink("", { campaign: "x" }), null);
});

test("the part through a mail proxy is a whole percentage", () => {
    assert.equal(proxiedShare({ loads: 15, proxied: 5 }), 33);
    assert.equal(proxiedShare({ loads: 0, proxied: 0 }), 0);
});

test("the e-mail group sits between Behavior and Live, and the pixels leave the manage menu", () => {
    assert.deepEqual(sectionGroups.map(({ label }) => label), ["Traffic", "Audience", "Behavior", "Email", "Live"]);
    const email = siteMenus({ href: (key) => `/sites/1/${key}`, active: (key) => key === "emails" }).find((menu) => menu.label === "Email");
    assert.deepEqual(email.items.map((item) => [item.key, item.to]), [["emails", "/sites/1/emails"], ["email-links", "/sites/1/email-links"]]);
    assert.equal(email.active, true);
    assert.ok(email.items[0].keywords.includes("pixel"));
    const siteLinks = { tracking: "/sites/1/tracking", pixels: "/sites/1/emails", sharing: "/sites/1/sharing", team: "/sites/1/team", edit: "/sites/1/edit" };
    assert.equal(manageItems({ siteLinks, screen: "x" }).some((item) => item.label === "Pixels"), false);
});
