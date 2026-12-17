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

import { sectionGroups } from "./navigation.mjs";

const live = sectionGroups.find(({ label }) => label === "Live").sections[0];

// The report menus of a site's top bar: one drop-down per group, each report with a line saying what it shows.
export function siteMenus({ href, active, extras = {} }) {
    return sectionGroups
        .filter(({ label }) => label !== "Live")
        .map(({ label, sections }) => {
            const items = sections
                .map(({ key, label: name, icon, description, keywords }) => ({
                key,
                label: name,
                icon,
                description,
                keywords,
                to: href(key),
                active: active(key),
            }))
                // A report without an address (an older page, a module test) is left out, and so is an empty menu.
                .filter((item) => item.to)
                // The entries a module places in this group come last.
                .concat(extras[label] ?? []);
            return { key: label.toLowerCase(), label, items, active: items.some((item) => item.active) };
        })
        .filter((menu) => menu.items.length);
}

// Live is a link, not a menu: it has one page.
export function liveEntry({ href, active }) {
    return { key: live.key, label: "Live", icon: live.icon, description: live.description, to: href(live.key), active: active(live.key) };
}

// Every setting has one place: the settings area, opened from the avatar menu. Its side menu lists the person's own
// account, then for an administrator the instance and its monitoring. `keywords` let the command palette find a
// setting by what it holds ("retention", "smtp") without knowing which page holds it.
const SETTINGS = [
    {
        key: "account",
        label: "your account",
        entries: [
            { label: "Profile & password", description: "Your name, e-mail address and password", icon: "i-tabler-user", link: "password.edit", screens: ["auth.password"], keywords: ["password", "name", "email", "mot de passe"] },
            { label: "Sign-in security", description: "Two-factor authentication, recovery codes and signed-in devices", icon: "i-tabler-shield-lock", link: "account.security", screens: ["account.security"], keywords: ["2fa", "two-factor", "devices", "sessions", "recovery codes"] },
        ],
    },
    {
        key: "instance",
        label: "instance",
        admin: true,
        entries: [
            { label: "General", description: "Name, address and timezone of the instance", icon: "i-tabler-settings", link: "settings", screens: ["settings"], keywords: ["name", "address", "url", "timezone"] },
            { label: "Data & storage", description: "Retention, storage quota and budget, country database", icon: "i-tabler-database", link: "settings.data", screens: ["settings.data"], keywords: ["retention", "quota", "budget", "storage", "geolocation", "country database", "mmdb"] },
            { label: "Mail", description: "How the instance sends e-mail", icon: "i-tabler-mail", link: "settings.mail", screens: ["settings.mail"], keywords: ["smtp", "e-mail", "sender", "outgoing"] },
            { label: "Access policy", description: "Sign-in rules every account of the instance follows", icon: "i-tabler-lock-access", link: "settings.security", screens: ["settings.security"], keywords: ["security", "2fa required", "sign-in policy", "access"] },
            { label: "Modules", description: "Install, enable and configure modules", icon: "i-tabler-puzzle", link: "modules", screens: ["modules", "modules.settings"], keywords: ["extensions", "install", "catalog", "plugins"], modules: true },
            { label: "License", description: "Your plan and the modules it includes", icon: "i-tabler-license", link: "settings.license", screens: ["settings.license"], keywords: ["plan", "subscription", "licence", "key"] },
            { label: "Updates", description: "Installed version and software updates", icon: "i-tabler-refresh", link: "settings.updates", screens: ["settings.updates"], keywords: ["version", "upgrade", "software update"] },
        ],
    },
    {
        key: "monitoring",
        label: "monitoring",
        admin: true,
        entries: [
            { label: "Health", description: "Processing, scheduler, e-mail queue and storage use", icon: "i-tabler-activity", link: "health", screens: ["health"], keywords: ["scheduler", "cron", "status", "processing"], flagged: true },
            { label: "Configuration audit", description: "What your settings imply, checked against thresholds", icon: "i-tabler-checklist", link: "health.audit", screens: ["health.audit"], keywords: ["audit", "checks", "configuration"] },
        ],
    },
];

export function settingsNav({ auth, links, screen, attention, moduleAdmin = [] }) {
    const admin = !!auth?.is_admin;
    return SETTINGS.filter((group) => admin || !group.admin)
        .map((group) => ({
            key: group.key,
            label: group.label,
            items: group.entries
                .filter((entry) => links[entry.link])
                .flatMap((entry) => {
                    const item = {
                        label: entry.label,
                        icon: entry.icon,
                        description: entry.description,
                        keywords: entry.keywords,
                        to: links[entry.link],
                        active: entry.screens.includes(screen),
                        ...(entry.flagged && attention ? { flag: "[!]", flagLabel: "Needs attention" } : {}),
                    };
                    return entry.modules ? [item, ...moduleAdmin] : [item];
                }),
        }))
        .filter((group) => group.items.length);
}

// The same pages for the command palette, as one flat list.
export function settingsPaletteItems(options) {
    return settingsNav(options).flatMap((group) => group.items.filter((item) => item.icon));
}

// What a person can do to a site besides reading it: set up tracking, share, give access, rename.
// A client (no canSeeSetup) gets none of them.
export function manageItems({ siteLinks, screen, canSeeSetup = true, canShare, canManageApiTokens, canUpdate }) {
    return [
        ...(canSeeSetup ? [{ label: "Tracking setup", icon: "i-tabler-code", to: siteLinks.tracking, active: ["sites.tracking", "sites.verify"].includes(screen) }] : []),
        ...(canShare ? [{ label: "Sharing", icon: "i-tabler-share", to: siteLinks.sharing, active: screen === "sites.sharing" }] : []),
        ...(canManageApiTokens ? [{ label: "API access", icon: "i-tabler-key", to: siteLinks["api-tokens"], active: screen === "sites.api-tokens" }] : []),
        ...(canSeeSetup ? [{ label: "Team", icon: "i-tabler-users", to: siteLinks.team, active: screen === "sites.team" }] : []),
        ...(canUpdate ? [{ label: "Site settings", icon: "i-tabler-settings", to: siteLinks.edit, active: screen === "sites.form" }] : []),
    ];
}

// "Alex Martin" becomes "AM": the mark of the person in the top bar.
export function initialsOf(name) {
    return String(name ?? "")
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join("");
}

// What names the workspace when no site is open.
export const workspaceName = (name) => `${String(name ?? "").split(/\s+/)[0]}'s workspace`;

/**
 * The menu behind the avatar, in four groups: who you are, Settings (the only way into the settings area), help and
 * appearance, the way out. Nothing in the first row of the bar carries the theme, the documentation or the repository.
 */
export function accountItems({ auth, links, docsUrl, repositoryUrl, attention, dark, onTheme, onSignOut }) {
    const admin = !!auth?.is_admin;
    // One entry for every setting: an administrator lands on the instance, anyone else on their own account.
    const settings = {
        label: "Settings",
        icon: "i-tabler-settings",
        description: admin ? (attention ? "Something needs your attention" : "Your account, the instance and its health") : "Your password and sign-in security",
        to: admin ? links.settings : links["password.edit"],
        ...(admin && attention ? { color: "warning", class: "is-warn" } : {}),
    };
    // The portal of a client wears the agency's brand: no link to the documentation or the source of Perysee.
    const portal = !!auth?.portal;
    const help = [
        ...(docsUrl && !portal ? [{ label: "Documentation", icon: "i-tabler-book-2", to: docsUrl, target: "_blank" }] : []),
        ...(repositoryUrl && !portal ? [{ label: "Source code", icon: "i-tabler-brand-github", to: repositoryUrl, target: "_blank" }] : []),
        { label: dark ? "Light mode" : "Dark mode", icon: dark ? "i-tabler-sun" : "i-tabler-moon", onSelect: onTheme },
    ];

    return [
        [{ label: `${auth?.name} · ${admin ? "admin" : portal ? "client" : "member"}`, type: "label" }],
        [settings],
        help,
        [{ label: "Sign out", icon: "i-tabler-logout", onSelect: onSignOut }],
    ];
}
