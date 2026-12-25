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

import { sectionList } from "./navigation.mjs";

// The sidebar of a site: the groups of the design, in order. Each entry is a report key of navigation.mjs.
const LAYOUT = [
    { key: "home", label: "Overview", keys: ["home", "realtime"] },
    { key: "reports", label: "Reports", keys: ["overview", "pages", "sources", "campaigns"], modules: ["traffic"] },
    { key: "audience", label: "Audience", keys: ["countries", "devices", "sessions"], modules: ["audience"] },
    { key: "behaviour", label: "Behaviour", keys: ["events", "goals", "funnels", "journeys", "broken-links", "errors", "performance", "reading", "crawlers"], modules: ["behavior"] },
    { key: "email", label: "Email", keys: ["emails", "email-links"], modules: ["email"] },
];
// What a report is called in the sidebar, where it differs from the one-line menus of the palette.
const NAMES = { overview: "Traffic" };
// The rail beside the menu: one button per section, each showing its groups.
const SECTIONS = [
    { key: "workspace", label: "Workspace", icon: "i-tabler-layout-grid", groups: ["workspace"] },
    { key: "home", label: "Overview", icon: "i-tabler-home", groups: ["home"] },
    { key: "analytics", label: "Analytics", icon: "i-tabler-chart-line", groups: ["reports", "audience"] },
    { key: "behaviour", label: "Behaviour", icon: "i-tabler-target", groups: ["behaviour"] },
    { key: "business", label: "Business", icon: "i-tabler-briefcase", groups: ["modules"] },
    { key: "email", label: "Email", icon: "i-tabler-mail", groups: ["email"] },
    { key: "manage", label: "Manage", icon: "i-tabler-adjustments-horizontal", groups: ["manage"], bottom: true },
];

/** The sections of the rail that have something to show, with whether the page on screen or a warning is in them. */
export function railSections(groups) {
    return SECTIONS.map((section) => {
        const own = section.groups.map((key) => groups.find((group) => group.key === key)).filter(Boolean);
        const items = own.flatMap((group) => group.items);

        return { key: section.key, label: section.label, icon: section.icon, bottom: !!section.bottom, groups: own, active: items.some((item) => item.active), flag: items.some((item) => item.flag) };
    }).filter((section) => section.groups.length);
}

/**
 * @param home      the entry of the site home ({ label, to, active }) or null
 * @param href      (key) => address of a report, or null when the report has no page
 * @param active    (key) => whether that report is open
 * @param modules   { zone: [items] } module entries by place (traffic, audience, behavior, email, reports)
 * @param menu      entries of modules that add a menu of their own
 * @param manage    the pages that manage the site (tracking, sharing, team…)
 */
export function sidebarGroups({ home, href, active, modules = {}, menu = [], manage = [] }) {
    const byKey = Object.fromEntries(sectionList.map((section) => [section.key, section]));
    const entry = (key) => {
        if (key === "home") return home ? { key, label: "Home", to: home.to, active: home.active } : null;
        const section = byKey[key];
        const to = section ? href(key) : null;
        return to ? { key, label: NAMES[key] ?? section.label, to, active: !!active(key), live: key === "realtime" } : null;
    };
    const groups = LAYOUT.map(({ key, label, keys, modules: zones = [] }) => ({
        key,
        label,
        items: [...keys.map(entry).filter(Boolean), ...zones.flatMap((zone) => modules[zone] ?? [])],
    }));
    groups.push({ key: "modules", label: "Business", items: [...(modules.reports ?? []), ...menu] }, { key: "manage", label: "Manage", items: manage });

    return groups.filter((group) => group.items.length);
}

// "⌘ K" on a Mac, "Ctrl K" anywhere else.
export function paletteShortcut(platform = "") {
    return /mac|iphone|ipad|ipod/i.test(platform) ? "⌘ K" : "Ctrl K";
}

// The period switch of the header: the presets the server knows, with the labels of the design.
export const PERIODS = [
    { key: "today", label: "24H", title: "Last 24 hours" },
    { key: "7d", label: "7D", title: "Last 7 days" },
    { key: "30d", label: "30D", title: "Last 30 days" },
    { key: "12m", label: "12M", title: "Last 12 months" },
];

const DAY = 86400000;
const monthDay = (iso) => new Date(`${iso}T00:00:00Z`).toLocaleDateString("en-US", { month: "short", day: "numeric", timeZone: "UTC" });
const span = (from, to) => Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / DAY) + 1;

/** "Nov 23 to Dec 22, vs previous 30 days": what the header says about the period on screen. */
export function periodSummary(period, comparing) {
    if (!period?.from || !period?.to) return "";
    const days = span(period.from, period.to);
    const range = days === 1 ? monthDay(period.to) : `${monthDay(period.from)} to ${monthDay(period.to)}`;

    return comparing ? `${range}, vs previous ${days === 1 ? "day" : `${days} days`}` : range;
}

/** The preset a period matches, or null for a custom range. */
export function presetOf(period, today) {
    if (!period?.from || !period?.to) return null;
    if (period.to !== today) return null;
    const days = span(period.from, period.to);
    return days === 1 ? "today" : days === 7 ? "7d" : days === 30 ? "30d" : days === 365 ? "12m" : null;
}
