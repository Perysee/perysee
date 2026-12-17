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
import SectionMenu from "./SectionMenu.vue";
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
              : key === "emails" || key === "email-links"
              ? p.value.screen === `sites.${key}`
              : p.value.screen === "sites.show" && (p.value.section || "overview") === key;
const siteHome = computed(() =>
    hasSite.value ? { label: "Home", to: p.value.siteLinks.show, active: p.value.screen === "sites.home" } : null,
);
// The home of a site carries its period in the second row: seven or thirty days, the comparison kept as it is.
const homePeriod = computed(() => {
    const params = new URLSearchParams((page.url ?? "").split("?")[1] ?? "");
    return params.get("period") || (params.has("from") ? "" : "30d");
});
const setHomePeriod = (period) => {
    const params = new URLSearchParams((page.url ?? "").split("?")[1] ?? "");
    const query = { period };
    if (params.get("compare") === "off") query.compare = "off";
    router.get(page.url.split("?")[0], query, { preserveScroll: true, preserveState: true });
};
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
        <div v-if="!p.auth || p.screen === 'install'" class="auth-shell">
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
        <div v-else class="perysee-shell">
            <header class="perysee-topbar">
                <div class="topbar-row">
                    <BrandLogo />
                    <span class="topbar-slash" aria-hidden="true">/</span>
                    <UDropdownMenu
                        v-if="hasSite"
                        :items="siteMenu"
                        :content="{ align: 'start', sideOffset: 6 }"
                        :ui="menuUi"
                    >
                        <button type="button" class="site-switch" :aria-label="`Switch site, current: ${p.website.name}`">
                            <span class="site-av" aria-hidden="true">{{ p.website.name.charAt(0).toUpperCase() }}</span>
                            <span class="site-switch-text"
                                ><strong>{{ p.website.name }}</strong
                                ><small>{{ p.website.domain }}</small></span
                            >
                            <UIcon name="i-tabler-chevron-down" class="site-caret" aria-hidden="true" />
                        </button>
                        <template #item-trailing="{ item }"><NavFlag :item="item" /></template>
                    </UDropdownMenu>
                    <span v-else class="workspace-name">{{ workspaceName(p.auth.name) }}</span>
                    <span class="topbar-spacer" />
                    <!-- Modules add actions here (an assistant): they receive the site on screen, or null. -->
                    <ModuleSlot
                        name="app.topbar.actions"
                        :site="hasSite ? p.website : null"
                        :modules="p.modules"
                        :can="p.can"
                        :auth="p.auth"
                    />
                    <button
                        type="button"
                        class="topbar-search"
                        aria-haspopup="dialog"
                        aria-keyshortcuts="Meta+K Control+K"
                        @click="paletteOpen = true"
                    >
                        <UIcon name="i-tabler-search" class="topbar-search-icon" aria-hidden="true" />
                        <span class="topbar-search-text">Search or jump to</span>
                        <kbd class="topbar-kbd">⌘K</kbd>
                    </button>
                    <Link v-if="p.auth.is_admin && p.adminAttention" :href="p.links.health" class="health-badge">
                        <i aria-hidden="true" /><span>{{ p.adminIssues }} {{ p.adminIssues === 1 ? "issue" : "issues" }}</span>
                    </Link>
                    <Link v-if="updateBadge" :href="updateBadge.href" class="health-badge update-badge" :title="updateBadge.title">
                        <UIcon name="i-tabler-arrow-big-up-lines" aria-hidden="true" /><span>Update available</span>
                    </Link>
                    <UDropdownMenu :items="accountMenu" :content="{ align: 'end', sideOffset: 6 }" :ui="menuUi">
                        <button type="button" class="account-avatar" aria-label="Account menu">
                            {{ initialsOf(p.auth.name) }}
                        </button>
                    </UDropdownMenu>
                </div>
                <nav class="perysee-sections" aria-label="Main navigation">
                    <template v-if="hasSite">
                        <Link
                            :href="siteHome.to"
                            class="section-link"
                            :class="{ 'is-active': siteHome.active }"
                            :aria-current="siteHome.active ? 'page' : undefined"
                            ><span>{{ siteHome.label }}</span></Link
                        >
                        <SectionMenu v-for="menu in menus" :key="menu.key" :label="menu.label" :items="menu.items" :active="menu.active" />
                        <Link
                            :href="live.to"
                            class="section-link"
                            :class="{ 'is-active': live.active }"
                            :aria-current="live.active ? 'page' : undefined"
                            ><span>{{ live.label }}</span
                            ><i class="live-dot" aria-hidden="true"
                        /></Link>
                        <Link
                            v-for="item in siteReports"
                            :key="item.to"
                            :href="item.to"
                            class="section-link"
                            :class="{ 'is-active': item.active }"
                            :aria-current="item.active ? 'page' : undefined"
                            ><span>{{ item.label }}</span></Link
                        >
                        <span class="topbar-spacer" />
                        <SectionMenu v-if="siteModules.length" label="Modules" :items="siteModules" align="end" />
                        <SectionMenu v-if="manage.length" label="Manage" :items="manage" :active="manage.some((item) => item.active)" align="end" />
                        <div v-if="p.screen === 'sites.home'" class="period-seg" role="group" aria-label="Period">
                            <button
                                v-for="preset in [
                                    { key: '7d', label: '7 days' },
                                    { key: '30d', label: '30 days' },
                                ]"
                                :key="preset.key"
                                type="button"
                                :aria-pressed="homePeriod === preset.key"
                                @click="setHomePeriod(preset.key)"
                            >{{ preset.label }}</button>
                        </div>
                    </template>
                    <template v-else>
                        <Link
                            v-for="item in workspaceLinks"
                            :key="item.to"
                            :href="item.to"
                            class="section-link"
                            :class="{ 'is-active': item.active }"
                            :aria-current="item.active ? 'page' : undefined"
                            ><span>{{ item.label }}</span></Link
                        >
                    </template>
                </nav>
            </header>
            <main id="main" class="perysee-scroll" :class="{ 'is-navigating': busy }" :aria-busy="busy">
                <div class="perysee-content" :class="{ 'is-home': p.screen === 'sites.home' }">
                    <SettingsLayout v-if="inSettings" :groups="settingsGroups"><slot /></SettingsLayout>
                    <slot v-else />
                </div>
            </main>
        </div>
    </UApp>
</template>
