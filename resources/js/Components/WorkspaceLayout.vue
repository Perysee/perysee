<script setup>
import { computed, ref, watch, onMounted, onBeforeUnmount } from "vue";
import { Head, router, usePage } from "@inertiajs/vue3";
import { useToast, defineShortcuts } from "@nuxt/ui/composables";
import { queryUrl, reportFilters } from "../interface-query.mjs";
import { createBusyTracker, httpErrorToast, networkErrorToast } from "../navigation-feedback.mjs";
import { remember, restore } from "../period-memory.mjs";
import { groupedItems, limitSites } from "../navigation.mjs";
import BrandLogo from "./BrandLogo.vue";
import ColorModeButton from "./ColorModeButton.vue";
import CommandPalette from "./CommandPalette.vue";
import NavFlag from "./NavFlag.vue";
import NavLeading from "./NavLeading.vue";
import { reportItems } from "../palette.mjs";
import { applyColorMode } from "../color-mode.mjs";
import { initials, siteAvatar } from "../site-avatar.mjs";
import { busiestSite } from "../home/metrics.mjs";
const page = usePage(),
    siteSearch = ref("");
const p = computed(() => page.props);
const title = computed(
    () =>
        ({
            "sites.index": "Sites",
            "sites.form": p.value.website?.id ? "Site settings" : "Add site",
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
            "sites.verify": "Verify installation",
            "sites.sharing": "Sharing",
            "sites.api-tokens": "API access",
            "sites.team": "Team",
            invitation: "Invitation",
            funnels: "Funnels",
            goals: "Goals",
            "goal.report": p.value.goal?.name || "Goal",
            "event.properties": "Event properties",
            "funnel.report": p.value.funnel?.name || "Funnel",
            journeys: "Journeys",
            dashboard: "Home",
            health: "Instance health",
            "health.audit": "Configuration audit",
            settings: "Instance settings",
            "settings.mail": "Mail",
            modules: "Modules",
            "modules.settings": "Module settings",
            "auth.login": "Sign in",
            "auth.password": "Password",
            install: "Install Perysee",
        })[p.value.screen] ||
        p.value.title ||
        p.value.branding?.name ||
        "Perysee",
);
// "consolidated Nov 9, 09:17", on the instance's own clock; nothing before the first consolidation.
const consolidated = computed(() =>
    p.value.consolidatedAt
        ? new Intl.DateTimeFormat("en-US", {
              timeZone: p.value.instanceTimezone || "UTC",
              month: "short",
              day: "numeric",
              hour: "2-digit",
              minute: "2-digit",
              hourCycle: "h23",
          }).format(new Date(p.value.consolidatedAt))
        : null,
);
const siteFlags = {
    waiting: { flag: "[..]", flagLabel: "Waiting for the first event" },
    silent: { flag: "[!!]", flagLabel: "No event for several days" },
};
// The sidebar square shows the first letter of a site, as designed; favicons stay on the other screens.
const sidebarAvatar = (site) => ({ alt: site.name, text: initials(site.name).slice(0, 1) });
// On Home, the square of the busiest site takes the accent, like its card.
const busiest = computed(() =>
    p.value.screen === "dashboard" && p.value.summaries ? busiestSite(p.value.sites.data, p.value.summaries)?.id : null,
);
const hasSite = computed(
    () => p.value.website?.id && p.value.screen !== "sites.index",
);
const moduleItems = (zone) =>
    (p.value.modules?.navigation?.[zone] ?? []).map((item) => ({
        label: item.label,
        icon: item.icon,
        to: item.url,
        active: p.value.currentUrl === item.url,
    }));
// The way back to the home page, offered everywhere, inside a site included.
const homeItem = computed(() => ({
    label: "Home",
    icon: "i-tabler-home",
    glyph: "~/",
    to: p.value.links.dashboard,
    active: p.value.screen === "dashboard",
}));
const workspaceNav = computed(() => [
    homeItem.value,
    {
        label: "All sites",
        icon: "i-tabler-world",
        glyph: "[]",
        to: p.value.links["sites.index"],
        active: p.value.screen === "sites.index",
    },
    ...moduleItems("workspace"),
]);
const siteModules = computed(() =>
    (p.value.modules?.menu ?? []).map((item) => ({
        label: item.label,
        icon: item.icon,
        to: item.url,
        active: p.value.currentUrl === item.url,
    })),
);
const matchingSites = computed(() =>
    p.value.navigation.filter((site) =>
        (site.name + " " + site.domain)
            .toLowerCase()
            .includes(siteSearch.value.toLowerCase()),
    ),
);
const quickSites = computed(() => {
    const { visible, hidden } = limitSites(matchingSites.value, 8);
    return [
        ...visible.map((site) => ({
            label: site.name,
            to: site.url,
            avatar: sidebarAvatar(site),
            active: site.id === p.value.website?.id,
            ...siteFlags[site.state],
            ...(site.id === busiest.value ? { class: "is-busiest" } : {}),
        })),
        ...(hidden
            ? [
                  {
                      label: `View all ${matchingSites.value.length} sites`,
                      to: p.value.links["sites.index"],
                      icon: "i-tabler-arrow-right",
                  },
              ]
            : []),
    ];
});
const openFirstSite = () => {
    const first = matchingSites.value[0];
    if (first) router.visit(first.url);
};
const nav = computed(() => {
    if (hasSite.value) {
        const values = {...reportFilters(page.url)};
        delete values.value;
        delete values.dimension;
        const dates = new URLSearchParams();
        const params = new URL(page.url, location.origin).searchParams;
        for (const key of ["from", "to", "period"])
            if (params.has(key)) dates.set(key, params.get(key));
        const moduleEntries = moduleItems("site");
        return [homeItem.value, ...groupedItems(({ key, label, icon, glyph, keywords }) => ({
            label,
            icon,
            glyph,
            keywords,
            to:
                queryUrl(p.value.siteLinks[key === "overview" ? "show" : key], key === "realtime" ? {} : {...values, ...Object.fromEntries(dates)}),
            active: key === "events" && p.value.screen === "event.properties" ? true : key === "goals" ? ["goals","goal.report"].includes(p.value.screen) : key === "funnels" ? ["funnels","funnel.report"].includes(p.value.screen) : key === "journeys" ? p.value.screen === "journeys" : p.value.screen === "sites.show" && (p.value.section || "overview") === key,
        })),
        ...(moduleEntries.length ? [{ label: "Modules", type: "label" }, ...moduleEntries] : []),
        ];
    }
    return workspaceNav.value;
});
const configNav = computed(() =>
    hasSite.value
        ? [
              {
                  label: "Tracking setup", glyph: "</>",
                  icon: "i-tabler-code",
                  to: p.value.siteLinks.tracking,
                  active: ["sites.tracking", "sites.verify"].includes(p.value.screen),
              },
              ...(p.value.canShare
                  ? [
                        {
                            label: "Sharing", glyph: "<<",
                            icon: "i-tabler-share",
                            to: p.value.siteLinks.sharing,
                            active: p.value.screen === "sites.sharing",
                        },
                    ]
                  : []),
              ...(p.value.canManageApiTokens
                  ? [
                        {
                            label: "API access", glyph: "$_",
                            icon: "i-tabler-key",
                            to: p.value.siteLinks["api-tokens"],
                            active: p.value.screen === "sites.api-tokens",
                        },
                    ]
                  : []),
              {
                  label: "Team", glyph: "::",
                  icon: "i-tabler-users",
                  to: p.value.siteLinks.team,
                  active: p.value.screen === "sites.team",
              },
              ...(p.value.canUpdate
                  ? [
                        {
                            label: "Site settings", glyph: "{}",
                            icon: "i-tabler-settings",
                            to: p.value.siteLinks.edit,
                            active: p.value.screen === "sites.form",
                        },
                    ]
                  : []),
          ]
        : [
              ...(p.value.auth?.is_admin
                  ? [
                        {
                            label: "Instance health",
                            icon: "i-tabler-activity",
                            glyph: "+-",
                            ...(p.value.adminAttention ? { flag: "[!]", flagLabel: "Needs attention" } : {}),
                            to: p.value.links.health,
                            active: p.value.screen === "health",
                        },
                        {
                            label: "Configuration audit", glyph: "=?",
                            icon: "i-tabler-checklist",
                            to: p.value.links["health.audit"],
                            active: p.value.screen === "health.audit",
                        },
                        {
                            label: "Instance settings", glyph: "{}",
                            icon: "i-tabler-settings",
                            to: p.value.links.settings,
                            active: p.value.screen === "settings",
                        },
                        {
                            label: "Mail", glyph: "@",
                            icon: "i-tabler-mail",
                            to: p.value.links["settings.mail"],
                            active: p.value.screen === "settings.mail",
                        },
                        {
                            label: "Security", glyph: "#!",
                            icon: "i-tabler-shield-lock",
                            to: p.value.links["settings.security"],
                            active: p.value.screen === "settings.security",
                        },
                        {
                            label: "Modules", glyph: "[+]",
                            icon: "i-tabler-puzzle",
                            to: p.value.links.modules,
                            active: p.value.screen === "modules",
                        },
                        ...moduleItems("admin"),
                    ]
                  : []),
              {
                  label: "Documentation", glyph: "->",
                  icon: "i-tabler-book-2",
                  to: p.value.docsUrl,
                  external: true,
              },
          ],
);
const siteMenu = computed(() => [
    p.value.navigation.map((site) => ({
        label: site.name,
        to: site.url,
        avatar: siteAvatar(site.favicon_url, site.name),
    })),
    [
        {
            label: "Home",
            to: p.value.links.dashboard,
            icon: "i-tabler-home",
        },
        {
            label: "All sites",
            to: p.value.links["sites.index"],
            icon: "i-tabler-world",
        },
    ],
]);
const accountMenu = computed(() => [
    [{ label: p.value.auth?.email, type: "label" }],
    [
        {
            label: "Password",
            to: p.value.links["password.edit"],
            icon: "i-tabler-key",
        },
        {
            label: "Security",
            to: p.value.links["account.security"],
            icon: "i-tabler-shield-lock",
        },
        ...(p.value.auth?.is_admin
            ? [
                  {
                      label: "Instance health",
                      to: p.value.links.health,
                      icon: "i-tabler-activity",
                  },
              ]
            : []),
    ],
    [
        {
            label: "Source code",
            icon: "i-tabler-brand-github",
            to: p.value.repositoryUrl,
            target: "_blank",
        },
        {
            label: "Sign out",
            icon: "i-tabler-logout",
            onSelect: () => router.post(p.value.links.logout),
        },
    ],
]);
const paletteOpen = ref(false);
const toggleColorMode = () => {
    let storage = null;
    try {
        storage = localStorage;
    } catch {
        // Appearance still works when storage is unavailable.
    }
    applyColorMode(!document.documentElement.classList.contains("dark"), document.documentElement, storage);
    window.dispatchEvent(new Event("perysee:color-mode"));
};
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
        { id: "sections", label: "This site", items: hasSite.value ? nav.value.filter((item) => item.type !== "label").map((item) => (item.active ? { ...item, suffix: "Current" } : item)) : [] },
        { id: "period", label: "Period", items: report.period },
        { id: "filters", label: "AI sources and browsers", items: report.filters },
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
            id: "actions",
            label: "Actions",
            items: [
                ...(p.value.links?.dashboard
                    ? [{ label: "Home", icon: "i-tabler-home", keywords: ["dashboard", "accueil", "overview"], to: p.value.links.dashboard, kbds: ["g", "h"], ...(p.value.screen === "dashboard" ? { active: true, suffix: "Current" } : {}) }]
                    : []),
                { label: "All sites", icon: "i-tabler-world", keywords: ["sites", "list"], to: p.value.links["sites.index"], kbds: ["g", "s"], ...(p.value.screen === "sites.index" ? { active: true, suffix: "Current" } : {}) },
                { label: "Add site", icon: "i-tabler-plus", keywords: ["new", "create", "ajouter", "nouveau"], to: p.value.links["sites.create"] },
                ...(hasFilterBar.value
                    ? [{ label: "Add a filter", icon: "i-tabler-filter-plus", keywords: ["filter", "filtre", "segment"], kbds: ["/"], run: () => window.dispatchEvent(new Event("perysee:open-filter")) }]
                    : []),
                { label: "Toggle light / dark mode", icon: "i-tabler-moon", keywords: ["theme", "dark", "light", "sombre", "clair", "appearance"], run: toggleColorMode },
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
    "g-d": () => p.value.auth && router.visit(p.value.links.dashboard),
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
    router.get(`${path}?${next}`, {}, { replace: true, preserveScroll: true });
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
onMounted(syncPeriod);
onBeforeUnmount(() => stops.forEach((stop) => stop()));
</script>
<template>
    <UApp>
        <Head :title="title" />
        <a href="#main" class="skip-link">Skip to content</a>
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
        <UDashboardGroup
            v-else
            unit="px"
            :persistent="false"
            class="perysee-shell"
        >
            <UDashboardSidebar
                :default-size="232"
                :min-size="232"
                :max-size="232"
                class="perysee-sidebar"
                :ui="{
                    root: 'border-0 bg-default',
                    header: 'h-16 px-6 border-0',
                    body: 'px-4 pt-1 pb-4 gap-0',
                    footer: 'px-4 pt-0 pb-4 border-0',
                    content: 'max-w-xs',
                }"
                aria-label="Main navigation"
            >
                <template #header><BrandLogo /></template>
                <div class="perysee-nav">
                    <UDropdownMenu
                        v-if="hasSite"
                        :items="siteMenu"
                        :content="{ align: 'start' }"
                        :ui="{ content: 'w-(--reka-dropdown-menu-trigger-width) min-w-56' }"
                    >
                        <button
                            type="button"
                            class="site-switch"
                            :aria-label="`Switch site, current: ${p.website.name}`"
                        >
                            <UAvatar
                                v-bind="siteAvatar(p.siteLinks.favicon, p.website.name)"
                                size="xs"
                                class="shrink-0"
                            />
                            <span class="site-switch-text"
                                ><strong>{{ p.website.name }}</strong
                                ><small>{{ p.website.domain }}</small></span
                            >
                            <UIcon
                                name="i-tabler-selector"
                                class="size-4 shrink-0 text-dimmed"
                                aria-hidden="true"
                            />
                        </button>
                    </UDropdownMenu>
                    <button
                        type="button"
                        class="sidebar-search"
                        aria-haspopup="dialog"
                        aria-keyshortcuts="Meta+K Control+K"
                        @click="paletteOpen = true"
                    >
                        <i aria-hidden="true">/</i>
                        <span>Search</span>
                        <span class="sidebar-keys"
                            ><UKbd value="meta" /><UKbd value="K"
                        /></span>
                    </button>
                    <p v-if="!hasSite" class="sidebar-label">workspace/</p>
                    <UNavigationMenu
                        :items="nav"
                        orientation="vertical"
                        color="neutral"
                        variant="pill"
                        class="sidebar-nav"
                    >
                        <template #item-leading="{ item }"><NavLeading :item="item" /></template>
                        <template #item-trailing="{ item }"><NavFlag :item="item" /></template>
                    </UNavigationMenu>
                    <section v-if="!hasSite" class="sidebar-sites">
                        <div class="sidebar-label">
                            <h2>your sites/</h2>
                            <UButton
                                :to="p.links['sites.create']"
                                label="+"
                                color="neutral"
                                variant="link"
                                class="sidebar-add"
                                aria-label="Add site"
                            />
                        </div>
                        <UInput
                            v-if="p.navigation.length > 5"
                            v-model="siteSearch"
                            placeholder="Find a site"
                            aria-label="Find a site"
                            size="sm"
                            class="w-full mb-2"
                            @keydown.enter="openFirstSite"
                        /><UNavigationMenu
                            :items="quickSites"
                            orientation="vertical"
                            color="neutral"
                            class="sidebar-nav"
                        >
                            <template #item-leading="{ item }"><NavLeading :item="item" /></template>
                            <template #item-trailing="{ item }"><NavFlag :item="item" /></template>
                        </UNavigationMenu>
                        <p
                            v-if="!quickSites.length"
                            class="text-xs text-muted px-2"
                        >
                            No matching sites.
                        </p>
                        <UButton
                            v-if="p.navigation.length > 8"
                            :to="p.links['sites.index']"
                            label="View all sites"
                            size="xs"
                            variant="link"
                            color="neutral"
                        />
                    </section>
                    <template v-if="hasSite && siteModules.length">
                        <p class="sidebar-label">workspace/</p>
                        <UNavigationMenu
                            :items="siteModules"
                            orientation="vertical"
                            color="neutral"
                            class="sidebar-nav"
                        />
                    </template>
                    <p class="sidebar-label">
                        {{ hasSite ? "configuration/" : "manage/" }}
                    </p>
                    <UNavigationMenu
                        :items="configNav"
                        orientation="vertical"
                        color="neutral"
                        class="sidebar-nav"
                    >
                        <template #item-leading="{ item }"><NavLeading :item="item" /></template>
                        <template #item-trailing="{ item }"><NavFlag :item="item" /></template>
                    </UNavigationMenu>
                </div>
                <template #footer>
                    <UDropdownMenu
                        :items="accountMenu"
                        :content="{ side: 'top', align: 'start' }"
                    >
                        <button type="button" class="sidebar-account" aria-label="Account menu">
                            <span class="square-avatar" aria-hidden="true">{{ initials(p.auth.name).slice(0, 1) }}</span>
                            <span class="sidebar-account-name">{{ p.auth.name }}</span>
                            <span class="sidebar-account-more" aria-hidden="true">::</span>
                        </button>
                    </UDropdownMenu>
                </template>
            </UDashboardSidebar>
            <UDashboardPanel
                id="workspace"
                class="perysee-workspace"
                :ui="{ root: 'min-h-0 h-full lg:not-last:border-e-0' }"
            >
                <header class="perysee-topbar">
                    <UDashboardSidebarToggle
                        color="neutral"
                        variant="ghost"
                        aria-label="Open navigation"
                    />
                    <p class="topbar-crumb">
                        <span>{{ p.branding.name }}</span>
                        <span aria-hidden="true">/</span>
                        <b>{{ title }}</b>
                    </p>
                    <div class="topbar-actions">
                        <span v-if="consolidated" class="topbar-fresh">consolidated {{ consolidated }}</span>
                        <ColorModeButton />
                        <a v-if="p.repositoryUrl" class="topbar-ghost" :href="p.repositoryUrl" target="_blank" rel="noopener">github</a>
                        <a v-if="p.docsUrl" class="topbar-ghost" :href="p.docsUrl" target="_blank" rel="noopener">docs</a>
                    </div>
                </header>
                <main
                    id="main"
                    scroll-region
                    class="perysee-scroll"
                    :class="{ 'is-navigating': busy }"
                    :aria-busy="busy"
                >
                    <div class="perysee-content" :class="{ 'is-home': p.screen === 'dashboard' }">
                        <slot />
                    </div>
                </main>
            </UDashboardPanel>
        </UDashboardGroup>
    </UApp>
</template>
