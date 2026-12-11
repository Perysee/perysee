import { sectionGroups } from "./navigation.mjs";

const live = sectionGroups.find(({ label }) => label === "Live").sections[0];

// The report menus of a site's top bar: one drop-down per group, each report with a line saying what it shows.
export function siteMenus({ href, active }) {
    return sectionGroups
        .filter(({ label }) => label !== "Live")
        .map(({ label, sections }) => {
            const items = sections.map(({ key, label: name, icon, description, keywords }) => ({
                key,
                label: name,
                icon,
                description,
                keywords,
                to: href(key),
                active: active(key),
            }));
            return { key: label.toLowerCase(), label, items, active: items.some((item) => item.active) };
        });
}

// Live is a link, not a menu: it has one page.
export function liveEntry({ href, active }) {
    return { key: live.key, label: "Live", icon: live.icon, description: live.description, to: href(live.key), active: active(live.key) };
}

// The administration pages, kept under one Settings menu of the workspace row.
export function settingsItems({ links, screen, attention }) {
    const entries = [
        { label: "Instance health", icon: "i-tabler-activity", link: "health", screen: "health", flagged: attention },
        { label: "Configuration audit", icon: "i-tabler-checklist", link: "health.audit", screen: "health.audit" },
        { label: "Instance settings", icon: "i-tabler-settings", link: "settings", screen: "settings" },
        { label: "Mail", icon: "i-tabler-mail", link: "settings.mail", screen: "settings.mail" },
        { label: "License", icon: "i-tabler-license", link: "settings.license", screen: "settings.license" },
        { label: "Security", icon: "i-tabler-shield-lock", link: "settings.security", screen: "settings.security" },
    ];
    return entries
        .filter((entry) => links[entry.link])
        .map((entry) => ({
            label: entry.label,
            icon: entry.icon,
            to: links[entry.link],
            active: screen === entry.screen,
            ...(entry.flagged ? { flag: "[!]", flagLabel: "Needs attention" } : {}),
        }));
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
 * The menu behind the avatar, in four groups: who you are, your account and the instance, help and appearance,
 * the way out. Nothing in the first row of the bar carries the theme, the documentation or the repository any more.
 */
export function accountItems({ auth, links, docsUrl, repositoryUrl, attention, dark, onTheme, onSignOut }) {
    const admin = !!auth?.is_admin;
    const account = [
        { label: "Password", icon: "i-tabler-key", description: "Change your sign-in password", to: links["password.edit"] },
        { label: "Security", icon: "i-tabler-shield-lock", description: "Two-factor sign-in and trusted devices", to: links["account.security"] },
    ];
    const instance = admin
        ? [
              { label: "Modules", icon: "i-tabler-puzzle", description: "Install and configure modules", to: links.modules },
              { label: "Settings", icon: "i-tabler-settings", description: "Instance, mail, security", to: links.settings },
              {
                  label: "Instance health",
                  icon: "i-tabler-activity",
                  description: attention ? "Something needs your attention" : "Collection, storage and scheduler",
                  to: links.health,
                  ...(attention ? { color: "warning", class: "is-warn" } : {}),
              },
          ]
        : [];
    // The portal of a client wears the agency's brand: no link to the documentation or the source of Perysee.
    const portal = !!auth?.portal;
    const help = [
        ...(docsUrl && !portal ? [{ label: "Documentation", icon: "i-tabler-book-2", to: docsUrl, target: "_blank" }] : []),
        ...(repositoryUrl && !portal ? [{ label: "Source code", icon: "i-tabler-brand-github", to: repositoryUrl, target: "_blank" }] : []),
        { label: dark ? "Light mode" : "Dark mode", icon: dark ? "i-tabler-sun" : "i-tabler-moon", onSelect: onTheme },
    ];

    return [
        [{ label: `${auth?.name} · ${admin ? "admin" : portal ? "client" : "member"}`, type: "label" }],
        [...account, ...instance],
        help,
        [{ label: "Sign out", icon: "i-tabler-logout", onSelect: onSignOut }],
    ];
}
