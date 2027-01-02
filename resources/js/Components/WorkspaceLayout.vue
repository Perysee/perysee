<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, ref, watch, onMounted, onBeforeUnmount } from "vue";
import { Head, Link, router, usePage } from "@inertiajs/vue3";
import { useToast, defineShortcuts } from "@nuxt/ui/composables";
import { queryUrl, reportFilters } from "../interface-query.mjs";
import { createBusyTracker, httpErrorToast, networkErrorToast } from "../navigation-feedback.mjs";
import { remember, restore } from "../period-memory.mjs";
import { accountItems, initialsOf, liveEntry, manageItems, settingsNav, settingsPaletteItems, siteMenus, workspaceName } from "../top-nav.mjs";
import BrandLogo from "./BrandLogo.vue";
import ColorModeButton from "./ColorModeButton.vue";
import ModuleSlot from "./ModuleSlot.vue";
import SettingsLayout from "./SettingsLayout.vue";
import CommandPalette from "./CommandPalette.vue";
import ConfirmDialog from "./ConfirmDialog.vue";
import NavFlag from "./NavFlag.vue";
import AppSidebar from "./ui/AppSidebar.vue";
import { paletteShortcut, sidebarGroups } from "../shell-nav.mjs";
import { menuUi } from "../menu-ui.mjs";
import { reportItems, siteReportItems } from "../palette.mjs";
import { applyColorMode } from "../color-mode.mjs";
import { initials, siteAvatar } from "../site-avatar.mjs";
const page = usePage(),
    siteSearch = ref("");
const p = computed(() => page.props);
// The badge of the bar when a newer Core or module version can be installed: to Updates for the Core, else to Modules.
const updateBadge = computed(() => {
    const updates = p.value.auth?.is_admin ? p.value.adminUpdates : null;
    if (!updates || (!updates.core && !updates.modules)) {
        return null;
    }
    const parts = [updates.core ? `Perysee ${updates.core}` : null, updates.modules ? `${updates.modules} module ${updates.modules === 1 ? "update" : "updates"}` : null].filter(Boolean);

    return { href: updates.core ? p.value.links["settings.updates"] : p.value.links.modules, title: `${parts.join(" and ")} available` };
});
const title = computed(
    () =>
        ({
            "sites.index": "Sites",
            "sites.form": p.value.website?.id ? "Site settings" : "Add site",
            "sites.home": p.value.website?.name || "Home",
            "sites.show": p.value.section
                ? {
                      pages: "Pages",
                      sources: "Sources",
                      campaigns: "Campaigns",
                      devices: "Devices & browsers",
                      countries: "Countries",
                      events: "Events",
                      sessions: "Sessions",
                      realtime: "Recent activity",
                  }[p.value.section]
                : p.value.website?.name || "Overview",
            "sites.tracking": "Tracking setup",
            "sites.verify": "Installation check",
            "sites.sharing": "Sharing",
            "sites.api-tokens": "API access",
            "sites.emails": "E-mail campaigns",
            "sites.email-links": "Campaign links",
            pixels: "E-mail pixels",
            "sites.team": "Team",
            invitation: "Invitation",
            funnels: "Funnels",
            goals: "Goals",
            "goal.report": p.value.goal?.name || "Goal",
            "event.properties": "Event properties",
            "funnel.report": p.value.funnel?.name || "Funnel",
            journeys: "Journeys",
            "sites.broken-links": "Broken links",
            "sites.errors": "Errors",
            "sites.performance": "Performance",
            "sites.reading": "Reading",
            "sites.crawlers": "AI crawlers",
            dashboard: "Sites",
            health: "Health",
            "health.audit": "Configuration audit",
            settings: "General",
            "settings.data": "Data & storage",
            "settings.updates": "Updates",
            "settings.security": "Access policy",
            "account.security": "Sign-in security",
            "settings.mail": "Mail",
            "settings.license": "License",
            modules: "Modules",
            "modules.settings": "Module settings",
            "auth.login": "Sign in",
            "auth.password": "Profile & password",
            install: "Install Perysee",
        })[p.value.screen] ||
        p.value.title ||
        p.value.branding?.name ||
        "Perysee",
);
const siteFlags = {
    waiting: { flag: "[..]", flagLabel: "Waiting for the first event" },
    silent: { flag: "[!!]", flagLabel: "No event for several days" },
};
const hasSite = computed(
    () => p.value.website?.id && p.value.screen !== "sites.index",
);
const moduleItems = (zone, place = null) =>
    (p.value.modules?.navigation?.[zone] ?? []).filter((item) => place === null || (item.place ?? "modules") === place).map((item) => ({
        label: item.label,
        icon: item.icon,
        keywords: item.keywords ?? [],
        to: item.url,
        active: p.value.currentUrl === item.url,
    }));
const siteModules = computed(() => [
    ...(p.value.modules?.menu ?? []).map((item) => ({
        label: item.label,
        icon: item.icon,
        to: item.url,
        active: p.value.currentUrl === item.url,
    })),
    ...moduleItems("site", "modules"),
]);
// Module reports sit beside Live; module pages that manage the site join the Manage menu.
const siteReports = computed(() => (hasSite.value ? moduleItems("site", "reports") : []));
// The period and filters chosen on a report follow the person to the next one.
const sectionParams = computed(() => {
    const values = { ...reportFilters(page.url) };
    delete values.value;
    delete values.dimension;
    const params = new URL(page.url, location.origin).searchParams;
    for (const key of ["from", "to", "period"]) if (params.has(key)) values[key] = params.get(key);
    return values;
});
const sectionHref = (key) =>
    p.value.siteLinks?.[key] ? queryUrl(p.value.siteLinks[key], key === "realtime" ? {} : sectionParams.value) : null;
const sectionActive = (key) =>
    key === "events" && p.value.screen === "event.properties"
        ? true
        : key === "goals"
          ? ["goals", "goal.report"].includes(p.value.screen)
          : key === "funnels"
            ? ["funnels", "funnel.report"].includes(p.value.screen)
            : key === "journeys"
              ? p.value.screen === "journeys"
              : key === "emails" || key === "email-links" || key === "broken-links" || key === "errors" || key === "performance" || key === "reading" || key === "crawlers"
              ? p.value.screen === `sites.${key}`
              : p.value.screen === "sites.show" && (p.value.section || "overview") === key;
const siteHome = computed(() =>
    hasSite.value ? { label: "Home", to: p.value.siteLinks.show, active: p.value.screen === "sites.home" } : null,
);
const menus = computed(() => (hasSite.value ? siteMenus({ href: sectionHref, active: sectionActive, extras: { Traffic: moduleItems("site", "traffic"), Audience: moduleItems("site", "audience"), Behavior: moduleItems("site", "behavior"), Email: moduleItems("site", "email") } }) : []));
const live = computed(() => (hasSite.value ? liveEntry({ href: sectionHref, active: sectionActive }) : null));
const manage = computed(() =>
    hasSite.value
        ? manageItems({
              siteLinks: p.value.siteLinks,
              screen: p.value.screen,
              canSeeSetup: p.value.can?.seeSetup ?? true,
              canShare: p.value.canShare,
              canManageApiTokens: p.value.canManageApiTokens,
              canUpdate: p.value.canUpdate,
          }).concat(moduleItems("site", "manage"))
        : [],
);
// Every setting lives in one area, opened from the avatar menu; its side menu also holds the admin pages of modules.
const settingsArgs = computed(() => ({
    auth: p.value.auth,
    links: p.value.links,
    screen: p.value.screen,
    attention: !!p.value.adminAttention,
    moduleAdmin: p.value.auth?.is_admin ? moduleItems("admin") : [],
}));
const settingsGroups = computed(() => settingsNav(settingsArgs.value));
const drawer = ref(false);
const shortcut = ref("Ctrl K");
const roleOf = (auth) => (auth?.is_admin ? "Administrator" : auth?.portal ? "Client" : "Member");
const sidebar = computed(() => {
    const modules = { traffic: moduleItems("site", "traffic"), audience: moduleItems("site", "audience"), behavior: moduleItems("site", "behavior"), email: moduleItems("site", "email"), reports: siteReports.value };
    if (hasSite.value) {
        return sidebarGroups({ home: siteHome.value, href: sectionHref, active: sectionActive, modules, menu: siteModules.value, manage: manage.value });
    }

    return [{ key: "workspace", label: "Workspace", items: workspaceLinks.value }];
});
const notices = computed(() => [
    ...(p.value.auth?.is_admin && p.value.adminAttention ? [{ to: p.value.links.health, kind: "health", label: `${p.value.adminIssues} ${p.value.adminIssues === 1 ? "issue" : "issues"}`, title: "Something needs your attention" }] : []),
    ...(updateBadge.value ? [{ to: updateBadge.value.href, kind: "update", label: "Update available", title: updateBadge.value.title }] : []),
]);
const sidebarSite = computed(() => {
    if (!hasSite.value) return null;
    const known = p.value.navigation?.find((site) => site.id === p.value.website.id);

    return { name: p.value.website.name, domain: p.value.website.domain, state: known?.state, avatar: siteAvatar(known?.favicon_url, p.value.website.name) };
});
const inSettings = computed(() => !hasSite.value && settingsGroups.value.some((group) => group.items.some((item) => item.active)));
// Outside a site the second row lists the workspace: its sites and the pages modules add to it. Settings are reached
// from the avatar menu only.
// A client of the portal has one page outside their sites: the list of them (ADR 017).
const workspaceLinks = computed(() => [
    ...(p.value.auth?.portal
        ? [{ label: "Your sites", to: p.value.links["sites.index"], active: p.value.screen === "sites.index" }]
        : [
              { label: "Sites", to: p.value.links.dashboard, active: p.value.screen === "dashboard" },
              { label: "All sites", to: p.value.links["sites.index"], active: p.value.screen === "sites.index" },
              ...(p.value.links.pixels ? [{ label: "Email", to: p.value.links.pixels, active: p.value.screen === "pixels" }] : []),
          ]),
    ...moduleItems("workspace"),
]);
// What the command palette offers for the open site: every report, then the pages that manage it.
const siteEntries = computed(() => [
    ...menus.value.flatMap((menu) => menu.items),
    ...(live.value ? [live.value] : []),
    ...siteReports.value,
    ...(siteHome.value ? [siteHome.value] : []),
    ...manage.value,
]);
const siteMenu = computed(() => [
    [
        { label: "Sites", to: p.value.links.dashboard, icon: "i-tabler-home" },
        { label: "All sites", to: p.value.links["sites.index"], icon: "i-tabler-world" },
    ],
    p.value.navigation.map((site) => ({
        label: site.name,
        to: site.url,
        avatar: siteAvatar(site.favicon_url, site.name),
        active: site.id === p.value.website?.id,
        ...siteFlags[site.state],
    })),
]);
const dark = ref(false);
const toggleColorMode = () => {
    let storage = null;
    try {
        storage = localStorage;
    } catch {
        // Appearance still works when storage is unavailable.
    }
    applyColorMode(!document.documentElement.classList.contains("dark"), document.documentElement, storage);
    window.dispatchEvent(new Event("perysee:color-mode"));
    dark.value = document.documentElement.classList.contains("dark");
};
const syncColorMode = () => (dark.value = document.documentElement.classList.contains("dark"));
const accountMenu = computed(() =>
    accountItems({
        auth: p.value.auth,
        links: p.value.links,
        docsUrl: p.value.docsUrl,
        repositoryUrl: p.value.repositoryUrl,
        attention: !!p.value.adminAttention,
        dark: dark.value,
        onTheme: toggleColorMode,
        onSignOut: () => router.post(p.value.links.logout),
    }),
);
const paletteOpen = ref(false);
const hasFilterBar = computed(
    () => hasSite.value && p.value.screen === "sites.show" && p.value.section !== "realtime",
);
const paletteGroups = computed(() => {
    const report = reportItems({
        url: page.url,
        currentUrl: p.value.currentUrl,
        period: p.value.period,
        siteLinks: hasSite.value && p.value.screen === "sites.show" ? p.value.siteLinks : null,
        overview: !p.value.section || p.value.section === "overview",
        brands: p.value.assets?.brands,
    });
    return [
        { id: "sections", label: "This site", items: siteEntries.value.map((item) => (item.active ? { ...item, suffix: "Current" } : item)) },
        { id: "period", label: "Period", items: report.period },
        { id: "filters", label: "AI sources and browsers", items: report.filters },
        ...(hasSite.value ? [] : [{ id: "reports", label: "Reports", searchOnly: true, items: siteReportItems(p.value.navigation) }]),
        {
            id: "sites",
            label: "Sites",
            items: p.value.navigation.map((site) => ({
                label: site.name,
                suffix: site.id === p.value.website?.id ? `${site.domain} · Current` : site.domain,
                active: site.id === p.value.website?.id,
                keywords: [site.domain, "site"],
                to: site.url,
                avatar: siteAvatar(site.favicon_url, site.name),
            })),
        },
        {
            id: "settings",
            label: "Settings",
            items: settingsPaletteItems(settingsArgs.value).map((item) => (item.active ? { ...item, suffix: "Current" } : item)),
        },
        {
            id: "actions",
            label: "Actions",
            items: [
                ...(p.value.links?.dashboard
                    ? [{ label: "Sites", icon: "i-tabler-home", keywords: ["home", "dashboard", "accueil", "overview"], to: p.value.links.dashboard, kbds: ["g", "h"], ...(p.value.screen === "dashboard" ? { active: true, suffix: "Current" } : {}) }]
                    : []),
                { label: "All sites", icon: "i-tabler-world", keywords: ["sites", "list"], to: p.value.links["sites.index"], kbds: ["g", "s"], ...(p.value.screen === "sites.index" ? { active: true, suffix: "Current" } : {}) },
                ...(p.value.links.pixels
                    ? [{ label: "E-mail pixels", icon: "i-tabler-mail", keywords: ["pixel", "tracking pixel", "e-mail", "email", "newsletter", "noscript", "ouverture"], to: p.value.links.pixels, ...(p.value.screen === "pixels" ? { active: true, suffix: "Current" } : {}) }]
                    : []),
                ...(p.value.links["sites.create"]
                    ? [{ label: "Add site", icon: "i-tabler-plus", keywords: ["new", "create", "ajouter", "nouveau"], to: p.value.links["sites.create"] }]
                    : []),
                ...(hasFilterBar.value
                    ? [{ label: "Add a filter", icon: "i-tabler-filter-plus", keywords: ["filter", "filtre", "segment"], kbds: ["/"], run: () => window.dispatchEvent(new Event("perysee:open-filter")) }]
                    : []),
                { label: dark.value ? "Light mode" : "Dark mode", icon: dark.value ? "i-tabler-sun" : "i-tabler-moon", keywords: ["theme", "dark", "light", "sombre", "clair", "appearance"], run: toggleColorMode },
                { label: "Sign out", icon: "i-tabler-logout", keywords: ["logout", "deconnexion"], run: () => router.post(p.value.links.logout) },
            ],
        },
    ];
});
const togglePalette = () => (paletteOpen.value = !paletteOpen.value);
defineShortcuts({
    meta_k: { usingInput: true, handler: togglePalette },
    ctrl_k: { usingInput: true, handler: togglePalette },
    "g-h": () => p.value.auth && router.visit(p.value.links.dashboard),
    "g-s": () => p.value.auth && router.visit(p.value.links["sites.index"]),
});
const toast = useToast(),
    busy = ref(false),
    tracker = createBusyTracker((value) => (busy.value = value));
watch(
    () => p.value.flash?.error,
    (error) => {
        if (error && p.value.auth)
            toast.add({ title: error, color: "error", icon: "i-tabler-alert-circle" });
    },
    { immediate: true },
);
watch(
    () => p.value.flash?.warning,
    (warning) => {
        if (warning && p.value.auth)
            toast.add({ title: warning, color: "warning", icon: "i-tabler-alert-triangle", duration: 15000 });
    },
    { immediate: true },
);
watch(
    () => p.value.flash?.status,
    (status) => {
        if (status && p.value.auth)
            toast.add({ title: status, color: "success", icon: "i-tabler-circle-check" });
    },
    { immediate: true },
);
const localStorageOrNull = () => {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
};
// The mount and Inertia's first "navigate" both sync the period: one visit for one target, not two.
let syncing = null;
function syncPeriod() {
    const site = p.value.website?.id;
    if (!site || p.value.screen !== "sites.show" || p.value.section === "realtime")
        return;
    const [path, search = ""] = page.url.split("?");
    const storage = localStorageOrNull();
    if (!storage) return;
    remember(storage, site, search);
    const restored = restore(storage, site, search);
    if (!restored) return;
    const next = new URLSearchParams(search);
    for (const [name, value] of new URLSearchParams(restored)) next.set(name, value);
    const target = `${path}?${next}`;
    if (target === syncing) return;
    syncing = target;
    router.get(target, {}, { replace: true, preserveScroll: true, onFinish: () => (syncing = null) });
}
const stops = [
    router.on("navigate", () => {
        syncPeriod();
    }),
    router.on("start", tracker.start),
    router.on("finish", tracker.finish),
    // Inertia 3 fires these two. Without a handler it shows the raw error page in a modal; keep that
    // modal while developing, where the exception page is useful.
    router.on("httpException", (event) => {
        if (!import.meta.env.DEV) event.preventDefault();
        toast.add(httpErrorToast(event.detail.response?.status));
    }),
    router.on("networkError", (event) => {
        event.preventDefault();
        toast.add(networkErrorToast());
    }),
];
onMounted(() => {
    syncPeriod();
    syncColorMode();
    shortcut.value = paletteShortcut(navigator.userAgentData?.platform || navigator.platform || "");
    window.addEventListener("perysee:color-mode", syncColorMode);
});
onBeforeUnmount(() => {
    stops.forEach((stop) => stop());
    window.removeEventListener("perysee:color-mode", syncColorMode);
});
</script>
<template>
    <UApp>
        <Head :title="title" />
        <a href="#main" class="skip-link">Skip to content</a>
        <ConfirmDialog />
        <CommandPalette
            v-if="p.auth && p.screen !== 'install'"
            v-model:open="paletteOpen"
            :groups="paletteGroups"
        />
        <div v-if="!p.auth || p.screen === 'install' || p.screen === 'connect.wordpress'" class="auth-shell">
            <div class="mb-9 flex items-center gap-6">
                <BrandLogo /><ColorModeButton />
            </div>
            <UAlert
                v-if="p.flash.status"
                color="success"
                variant="soft"
                :description="p.flash.status"
                class="max-w-xl mb-5"
            />
            <main
                id="main"
                :class="
                    p.screen === 'install' ? 'w-full max-w-2xl' : 'auth-card'
                "
            >
                <slot />
            </main>
            <p class="text-xs text-muted mt-8">
                Your data. Your infrastructure.
            </p>
        </div>
        <div v-else-if="p.screen === 'sites.onboarding'" class="focus-shell">
            <BrandLogo class="focus-logo" />
            <main id="main" class="onb-card"><slot /></main>
        </div>
        <UDashboardGroup v-else :persistent="false" :ui="{ base: 'app static overflow-visible' }">
            <AppSidebar
                v-model:open="drawer"
                :groups="sidebar"
                :site="sidebarSite"
                :site-items="siteMenu"
                :workspace="workspaceName(p.auth.name)"
                :shortcut="shortcut"
                :user="{ name: p.auth.name, role: roleOf(p.auth) }"
                :account-items="accountMenu"
                :dark="dark"
                :notices="notices"
                @search="paletteOpen = true; drawer = false"
                @theme="toggleColorMode"
                @navigate="drawer = false"
            />
            <UDashboardPanel :ui="{ root: 'min-h-0 lg:not-last:border-e-0' }">
                <main id="main" class="sheet" :class="{ 'is-navigating': busy }" :aria-busy="busy">
                    <div class="sheet-bar">
                        <UButton color="neutral" variant="ghost" icon="i-tabler-menu-2" aria-label="Open the menu" :aria-expanded="drawer" @click="drawer = true" />
                        <BrandLogo />
                    </div>
                    <SettingsLayout v-if="inSettings" :groups="settingsGroups"><slot /></SettingsLayout>
                    <slot v-else />
                </main>
            </UDashboardPanel>
            <!-- Modules add actions here (an assistant): they receive the site on screen, or null. They float over the
                 corner of the page, within reach on every screen. -->
            <div class="ask-dock">
                <ModuleSlot name="app.topbar.actions" :site="hasSite ? p.website : null" :modules="p.modules" :can="p.can" :auth="p.auth" />
            </div>
        </UDashboardGroup>
    </UApp>
</template>
