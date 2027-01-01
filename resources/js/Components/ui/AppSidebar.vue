<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, ref, watch } from "vue";
import { Link } from "@inertiajs/vue3";
import BrandLogo from "../BrandLogo.vue";
import NavFlag from "../NavFlag.vue";
import { menuUi } from "../../menu-ui.mjs";
import { railSections } from "../../shell-nav.mjs";

// The sidebar: the brand over two columns. The rail picks a section (and holds search, theme and account), the menu
// beside it shows that section only. No route or permission logic lives here.
const props = defineProps({
    groups: { type: Array, required: true },
    site: { type: Object, default: null },
    siteItems: { type: Array, default: () => [] },
    workspace: { type: String, default: "" },
    shortcut: { type: String, default: "Ctrl K" },
    user: { type: Object, required: true },
    accountItems: { type: Array, default: () => [] },
    dark: { type: Boolean, default: false },
    notices: { type: Array, default: () => [] },
});
defineEmits(["search", "theme", "navigate"]);
// Below 768 px the sidebar is the slideover of UDashboardSidebar.
const open = defineModel("open", { type: Boolean, default: false });
const sidebarUi = {
    root: "hidden md:flex min-w-0 w-full min-h-0 border-0 sticky top-0 h-screen",
    body: "p-0 sm:p-0 gap-0 overflow-hidden",
    header: "hidden",
    content: "md:hidden w-[264px] max-w-[264px] bg-(--shell)",
    overlay: "md:hidden",
};

const sections = computed(() => railSections(props.groups));
// The section of the page on screen is open; a press on the rail shows another one until the page changes.
const picked = ref(null);
const current = computed(() => sections.value.find((section) => section.active) ?? sections.value[0]);
const shown = computed(() => sections.value.find((section) => section.key === picked.value) ?? current.value);
watch(
    () => props.groups.flatMap((group) => group.items).find((item) => item.active)?.to,
    () => (picked.value = null),
);
</script>
<template>
    <UDashboardSidebar v-model:open="open" :toggle="false" :ui="sidebarUi" :menu="{ title: 'Menu', description: 'Main navigation' }">
    <nav class="sidebar" aria-label="Main navigation" @click="(event) => event.target.closest('a') && $emit('navigate')">
        <div class="sb-head"><BrandLogo /></div>
        <div class="sb-cols">
            <div class="sb-rail">
                <UButton color="neutral" square class="relative size-9 justify-center text-lg"
                    v-for="section in sections.filter((entry) => !entry.bottom)"
                    :key="section.key"
                    
                    
                    :variant="section.key === shown?.key ? 'soft' : 'ghost'"
                    :aria-label="section.label"
                    :title="section.label"
                    :aria-pressed="section.key === shown?.key"
                    @click="picked = section.key"
                 :icon="section.icon">
                    <UChip v-if="section.flag" standalone inset class="absolute end-1.5 top-1.5" />
                </UButton>
                <span class="sb-fill" />
                <UButton color="neutral" square class="relative size-9 justify-center text-lg"   aria-label="Search" :title="`Search (${shortcut})`" aria-haspopup="dialog" aria-keyshortcuts="Meta+K Control+K" @click="$emit('search')" variant="ghost" icon="i-tabler-search">
                    <kbd class="sr-only">{{ shortcut }}</kbd>
                </UButton>
                <UButton color="neutral" square class="relative size-9 justify-center text-lg"
                    v-for="section in sections.filter((entry) => entry.bottom)"
                    :key="section.key"
                    
                    
                    :variant="section.key === shown?.key ? 'soft' : 'ghost'"
                    :aria-label="section.label"
                    :title="section.label"
                    :aria-pressed="section.key === shown?.key"
                    @click="picked = section.key"
                 :icon="section.icon">
                    <UChip v-if="section.flag" standalone inset class="absolute end-1.5 top-1.5" />
                </UButton>
                <!-- Where the actions of modules (the assistant) sit on a large screen. -->
                <span class="sb-ask" aria-hidden="true" />
                <UButton color="neutral" square class="relative size-9 justify-center text-lg"   :aria-label="dark ? 'Switch to light mode' : 'Switch to dark mode'" :aria-pressed="dark" @click="$emit('theme')" variant="ghost" :icon="dark ? 'i-tabler-sun' : 'i-tabler-moon'">
                    
                </UButton>
                <div class="sb-foot">
                    <UDropdownMenu :items="accountItems" :content="{ align: 'start', side: 'top', sideOffset: 6 }" :ui="menuUi">
                        <UButton color="neutral" square class="relative size-9 justify-center text-lg"   aria-label="Account menu" :title="`${user.name}, ${user.role}`" variant="ghost">
                            <UAvatar :text="user.name.charAt(0).toUpperCase()" size="2xs" />
                            <span class="sr-only"><strong>{{ user.name }}</strong><small>{{ user.role }}</small></span>
                        </UButton>
                    </UDropdownMenu>
                </div>
            </div>
            <div class="sb-panel">
                <UDropdownMenu v-if="site" :items="siteItems" :content="{ align: 'start', sideOffset: 6 }" :ui="menuUi">
                    <UButton color="neutral" variant="ghost" block trailing-icon="i-tabler-selector" class="justify-start" :aria-label="`Switch site, current: ${site.name}`">
                        <UAvatar v-if="site.avatar" v-bind="site.avatar" size="3xs" class="sb-fav" />
                        <span class="truncate">{{ site.domain || site.name }}</span>
                        <UChip v-if="site.state && site.state !== 'ok'" standalone inset size="sm" :color="site.state === 'warning' ? 'warning' : 'error'" />
                        </UButton>
                    <template #item-trailing="{ item }"><NavFlag :item="item" /></template>
                </UDropdownMenu>
                <div v-else-if="workspace" class="sb-site" role="note"><span class="name">{{ workspace }}</span></div>
                <div class="sb-menu">
                    <div v-for="section in sections" v-show="section.key === shown?.key" :key="section.key" class="sb-section" :data-section="section.key">
                        <template v-for="group in section.groups" :key="group.key">
                            <p class="sb-label">{{ group.label }}</p>
                            <Link
                                v-for="item in group.items"
                                :key="item.to"
                                :href="item.to"
                                class="sb-link"
                                :class="{ 'is-active': item.active }"
                                :aria-current="item.active ? 'page' : undefined"
                            >
                                {{ item.label }}<NavFlag v-if="item.flag" :item="item" /><span v-if="item.live" class="mark is-live" aria-hidden="true" />
                            </Link>
                        </template>
                    </div>
                </div>
                <template v-for="notice in notices" :key="notice.to">
                    <Link :href="notice.to" class="sb-notice" :class="{ 'is-update': notice.kind === 'update' }" :title="notice.title"><i aria-hidden="true" />{{ notice.label }}</Link>
                </template>
            </div>
        </div>
    </nav>
    </UDashboardSidebar>
</template>
