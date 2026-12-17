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
import { accountItems, initialsOf, liveEntry, manageItems, settingsNav, settingsPaletteItems, siteMenus, workspaceName } from "../../resources/js/top-nav.mjs";

const href = (key) => `/sites/1/${key}`;

test("a site has four section menus, each report carrying a one-line description", () => {
    const menus = siteMenus({ href, active: () => false });

    assert.deepEqual(
        menus.map((menu) => menu.label),
        ["Traffic", "Audience", "Behavior", "Email"],
    );
    for (const item of menus.flatMap((menu) => menu.items)) {
        assert.ok(item.description.length > 10, `${item.label} says what it shows`);
        assert.ok(!item.description.includes("\n"), `${item.label} fits on one line`);
        assert.equal(item.to, href(item.key));
    }
});

test("the entries a module places in the Email group join that menu, after the reports of the Core", () => {
    const extras = { Email: [{ label: "Short links", icon: "i-tabler-link", to: "/modules/short-links", active: true, keywords: ["qr"] }] };
    const menus = siteMenus({ href, active: () => false, extras });
    const email = menus.find((menu) => menu.label === "Email");

    assert.deepEqual(email.items.map((item) => item.label).slice(-1), ["Short links"]);
    assert.equal(email.items.at(-1).to, "/modules/short-links");
    assert.equal(email.active, true);
    assert.equal(menus.find((menu) => menu.label === "Traffic").items.some((item) => item.label === "Short links"), false);
});

test("a module can join the Behavior menu instead of adding a tab", () => {
    const extras = { Behavior: [{ label: "Forms", icon: "i-tabler-forms", to: "/modules/forms", active: false, keywords: [] }] };
    const menus = siteMenus({ href, active: () => false, extras });

    assert.equal(menus.find((menu) => menu.label === "Behavior").items.at(-1).label, "Forms");
    assert.equal(menus.find((menu) => menu.label === "Email").items.some((item) => item.label === "Forms"), false);
});

test("the menu of the report you are on is marked active, the others are not", () => {
    const menus = siteMenus({ href, active: (key) => key === "funnels" });

    assert.deepEqual(
        menus.map((menu) => menu.active),
        [false, false, true, false],
    );
    assert.equal(menus[2].items.find((item) => item.key === "funnels").active, true);
});

test("the Traffic menu opens on the overview report, which has its own address", () => {
    const menus = siteMenus({ href: (key) => (key === "overview" ? "/sites/1/overview" : `/sites/1/${key}`), active: () => false });

    assert.equal(menus[0].items[0].key, "overview");
    assert.equal(menus[0].items[0].to, "/sites/1/overview");
});

test("Live is a plain link to the recent activity, not a menu", () => {
    const entry = liveEntry({ href, active: (key) => key === "realtime" });

    assert.equal(entry.to, "/sites/1/realtime");
    assert.equal(entry.label, "Live");
    assert.equal(entry.active, true);
    assert.equal(entry.items, undefined);
});

const links = {
    health: "/health",
    "health.audit": "/health/audit",
    settings: "/settings",
    "settings.data": "/settings/data",
    "settings.mail": "/settings/mail",
    "settings.license": "/settings/license",
    "settings.security": "/settings/security",
    "settings.updates": "/settings/updates",
    modules: "/settings/modules",
    "password.edit": "/account/password",
    "account.security": "/account/security",
};
const admin = { name: "Alex Martin", is_admin: true };
const member = { name: "Bo Lee", is_admin: false };
const nav = (extra = {}) => settingsNav({ auth: admin, links, screen: "x", attention: false, ...extra });
const shape = (groups) => groups.map((group) => [group.label, group.items.map((item) => item.label)]);

test("an administrator finds every setting in one place: the account, the instance, then its monitoring", () => {
    assert.deepEqual(shape(nav()), [
        ["your account", ["Profile & password", "Sign-in security"]],
        ["instance", ["General", "Data & storage", "Mail", "Access policy", "Modules", "License", "Updates"]],
        ["monitoring", ["Health", "Configuration audit"]],
    ]);
});

test("a member and a client of the portal only find their own account", () => {
    assert.deepEqual(shape(nav({ auth: member })), [["your account", ["Profile & password", "Sign-in security"]]]);
    assert.deepEqual(shape(nav({ auth: { name: "Cy", is_admin: false, portal: true } })), [["your account", ["Profile & password", "Sign-in security"]]]);
});

test("the page you are on is marked, a module's settings page counts as Modules", () => {
    const active = (screen) => nav({ screen }).flatMap((group) => group.items).filter((item) => item.active).map((item) => item.label);

    assert.deepEqual(active("settings.data"), ["Data & storage"]);
    assert.deepEqual(active("modules.settings"), ["Modules"]);
    assert.deepEqual(active("auth.password"), ["Profile & password"]);
});

test("Health carries the attention flag when the instance needs it", () => {
    const health = (attention) => nav({ attention }).at(-1).items[0];

    assert.equal(health(true).flag, "[!]");
    assert.equal(health(false).flag, undefined);
});

test("a page whose link is missing is not listed, and the pages of admin modules sit with Modules", () => {
    const { "settings.mail": _mail, ...without } = links;
    const instance = (extra) => nav(extra)[1].items.map((item) => item.label);

    assert.ok(!instance({ links: without }).includes("Mail"));
    assert.deepEqual(instance({ moduleAdmin: [{ label: "Agency", to: "/agency", active: false }] }).slice(4, 6), ["Modules", "Agency"]);
});

test("the command palette finds a setting by what it holds, not only by its page", () => {
    const items = settingsPaletteItems({ auth: admin, links, screen: "x", attention: false });
    const find = (word) => items.filter((item) => [item.label, ...(item.keywords ?? [])].some((text) => text.toLowerCase().includes(word))).map((item) => item.label);

    assert.ok(find("retention").includes("Data & storage"));
    assert.ok(find("smtp").includes("Mail"));
    assert.ok(find("2fa").includes("Sign-in security"));
    assert.ok(find("version").includes("Updates"));
    assert.ok(items.every((item) => item.to && item.icon));
    assert.deepEqual(settingsPaletteItems({ auth: member, links, screen: "x", attention: false }).map((item) => item.label), ["Profile & password", "Sign-in security"]);
});

test("the manage menu of a site follows what the person may do", () => {
    const siteLinks = { tracking: "/t", sharing: "/s", "api-tokens": "/a", team: "/m", edit: "/e" };
    const all = manageItems({ siteLinks, screen: "sites.team", canShare: true, canManageApiTokens: true, canUpdate: true });
    assert.deepEqual(
        all.map((item) => item.label),
        ["Tracking setup", "Sharing", "API access", "Team", "Site settings"],
    );
    assert.equal(all.find((item) => item.active).label, "Team");

    const member = manageItems({ siteLinks, screen: "x", canShare: false, canManageApiTokens: false, canUpdate: false });
    assert.deepEqual(
        member.map((item) => item.label),
        ["Tracking setup", "Team"],
    );

    // A client reads the statistics only: no setup, no team (ADR 017).
    const client = manageItems({ siteLinks, screen: "x", canSeeSetup: false, canShare: false, canManageApiTokens: false, canUpdate: false });
    assert.deepEqual(client, []);
});

const account = (extra = {}) => ({
    auth: { name: "Alex Martin", email: "alex@example.test", is_admin: true },
    links: { ...links, "password.edit": "/account/password", "account.security": "/account/security", logout: "/logout" },
    docsUrl: "https://docs.example.test",
    repositoryUrl: "https://github.example.test/perysee",
    attention: false,
    dark: false,
    onTheme: () => {},
    onSignOut: () => {},
    ...extra,
});
const labels = (groups) => groups.map((group) => group.map((item) => item.label));

test("the avatar menu names the person and their role, then one Settings entry, the help and the way out", () => {
    const groups = accountItems(account());

    assert.deepEqual(labels(groups), [["Alex Martin · admin"], ["Settings"], ["Documentation", "Source code", "Dark mode"], ["Sign out"]]);
    assert.equal(groups[0][0].type, "label");
    assert.equal(groups[1][0].to, "/settings");
});

test("a member's Settings opens their account, and a client is named a client without links to Perysee", () => {
    const memberGroups = accountItems(account({ auth: { name: "Bo Lee", email: "bo@example.test", is_admin: false } }));
    const client = accountItems(account({ auth: { name: "Cy Client", email: "cy@example.test", is_admin: false, portal: true } }));

    assert.deepEqual(labels(memberGroups), [["Bo Lee · member"], ["Settings"], ["Documentation", "Source code", "Dark mode"], ["Sign out"]]);
    assert.equal(memberGroups[1][0].to, "/account/password");
    assert.deepEqual(labels(client), [["Cy Client · client"], ["Settings"], ["Dark mode"], ["Sign out"]]);
});

test("Settings says what it holds, and turns amber when the instance needs attention", () => {
    const settings = (attention) => accountItems(account({ attention }))[1][0];

    assert.ok(settings(false).description);
    assert.equal(settings(true).color, "warning");
    assert.equal(settings(false).color, undefined);
    assert.equal(accountItems(account({ attention: true, auth: { name: "Bo", is_admin: false } }))[1][0].color, undefined);
});

test("the theme entry names the mode it leads to, and the documentation and repository open elsewhere", () => {
    const light = accountItems(account())[2];
    const dark = accountItems(account({ dark: true }))[2];

    assert.equal(light[2].label, "Dark mode");
    assert.equal(dark[2].label, "Light mode");
    assert.equal(light[0].target, "_blank");
    assert.equal(typeof light[2].onSelect, "function");
});

test("without a documentation or repository address the entries are not offered", () => {
    const labelsOf = labels(accountItems(account({ docsUrl: null, repositoryUrl: null })));

    assert.deepEqual(labelsOf[2], ["Dark mode"]);
});

test("initials and workspace name come from the person's name", () => {
    assert.equal(initialsOf("Alex Martin"), "AM");
    assert.equal(initialsOf("ada"), "A");
    assert.equal(workspaceName("Alex Martin"), "Alex's workspace");
    assert.equal(workspaceName("Bo"), "Bo's workspace");
});

test("every setting in the command palette says what it holds, like the report rows", () => {
    const links = Object.fromEntries(["password.edit", "account.security", "settings", "settings.data", "settings.mail", "settings.security", "modules", "settings.license", "settings.updates", "health", "health.audit"].map((key) => [key, `/${key}`]));
    const items = settingsPaletteItems({ auth: { is_admin: true }, links, screen: "dashboard" });
    assert.equal(items.length, 11);
    for (const item of items) assert.ok(item.description?.length > 10, `${item.label} has a description`);
});
