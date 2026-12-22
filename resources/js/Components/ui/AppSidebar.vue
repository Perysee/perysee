<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { Link } from "@inertiajs/vue3";
import BrandLogo from "../BrandLogo.vue";
import NavFlag from "../NavFlag.vue";
import { menuUi } from "../../menu-ui.mjs";

// The sidebar: brand, site switcher, search, the groups of reports, then who is signed in. It only shows what the
// layout hands it; no route or permission logic lives here.
defineProps({
    groups: { type: Array, required: true },
    site: { type: Object, default: null },
    siteItems: { type: Array, default: () => [] },
    workspace: { type: String, default: "" },
    shortcut: { type: String, default: "Ctrl K" },
    user: { type: Object, required: true },
    accountItems: { type: Array, default: () => [] },
    settingsHref: { type: String, default: null },
    dark: { type: Boolean, default: false },
    notices: { type: Array, default: () => [] },
});
defineEmits(["search", "theme", "navigate"]);
</script>
<template>
    <nav class="sidebar" aria-label="Main navigation" @click="(event) => event.target.closest('a') && $emit('navigate')">
        <BrandLogo />
        <UDropdownMenu v-if="site" :items="siteItems" :content="{ align: 'start', sideOffset: 6 }" :ui="menuUi">
            <button type="button" class="sb-site" :aria-label="`Switch site, current: ${site.name}`">
                <span :class="['dot', site.state ? `is-${site.state}` : '']" aria-hidden="true" />
                <span class="name">{{ site.domain || site.name }}</span>
                <UIcon name="i-tabler-chevron-down" class="caret" aria-hidden="true" />
            </button>
            <template #item-trailing="{ item }"><NavFlag :item="item" /></template>
        </UDropdownMenu>
        <div v-else-if="workspace" class="sb-site" role="note"><span class="name">{{ workspace }}</span></div>
        <button type="button" class="sb-search" aria-haspopup="dialog" aria-keyshortcuts="Meta+K Control+K" @click="$emit('search')">
            <UIcon name="i-tabler-search" aria-hidden="true" />
            <span>Search…</span>
            <kbd>{{ shortcut }}</kbd>
        </button>
        <div class="sb-actions"><slot /></div>
        <template v-for="group in groups" :key="group.key">
            <p class="sb-label">{{ group.label }}</p>
            <Link
                v-for="item in group.items"
                :key="item.to"
                :href="item.to"
                class="sb-link"
                :class="{ 'is-active': item.active }"
                :aria-current="item.active ? 'page' : undefined"
            >
                {{ item.label }}<NavFlag v-if="item.flag" :item="item" /><span :class="['mark', { 'is-live': item.live }]" aria-hidden="true" />
            </Link>
        </template>
        <template v-for="notice in notices" :key="notice.to">
            <Link :href="notice.to" class="sb-notice" :class="{ 'is-update': notice.kind === 'update' }" :title="notice.title"><i aria-hidden="true" />{{ notice.label }}</Link>
        </template>
        <div class="sb-foot">
            <UDropdownMenu :items="accountItems" :content="{ align: 'start', side: 'top', sideOffset: 6 }" :ui="menuUi">
                <button type="button" class="sb-user" aria-label="Account menu">
                    <span class="sb-avatar" aria-hidden="true"><UIcon name="i-tabler-user" /></span>
                    <span class="who"><strong>{{ user.name }}</strong><small>{{ user.role }}</small></span>
                </button>
            </UDropdownMenu>
            <button type="button" class="sb-icon" :aria-label="dark ? 'Switch to light mode' : 'Switch to dark mode'" :aria-pressed="dark" @click="$emit('theme')">
                <UIcon :name="dark ? 'i-tabler-sun' : 'i-tabler-moon'" aria-hidden="true" />
            </button>
            <Link v-if="settingsHref" :href="settingsHref" class="sb-icon" aria-label="Settings"><UIcon name="i-tabler-settings" aria-hidden="true" /></Link>
        </div>
    </nav>
</template>
