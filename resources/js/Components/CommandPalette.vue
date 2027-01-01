<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, ref, watch, nextTick } from "vue";
import { router } from "@inertiajs/vue3";
const props = defineProps({
    groups: { type: Array, default: () => [] },
});
const open = defineModel("open", { type: Boolean, default: false });
const fuse = {
    fuseOptions: {
        ignoreLocation: true,
        threshold: 0.2,
        keys: ["label", "suffix", "keywords"],
    },
    resultLimit: 40,
    matchAllWhenSearchEmpty: true,
};
// Every row must render as the same element: mixing links and buttons makes Vue swap the
// node under the highlighted row when the list is filtered, which loses the highlight.
const go = ({ to, run, ...item }) => ({
    ...item,
    class: item.active ? ["palette-current", item.class] : item.class,
    onSelect: () => {
        open.value = false;
        if (to) router.visit(to);
        else run?.();
    },
});
const searchTerm = ref("");
const panel = ref(null);
// Each opening starts from an empty search: the last query is not what the person looks for next.
watch(open, (value) => {
    if (value) searchTerm.value = "";
});
const announcement = ref("");
watch([searchTerm, open], async () => {
    announcement.value = "";
    await nextTick();
    setTimeout(() => {
        if (!open.value || !panel.value) return;
        const count = panel.value.querySelectorAll('[role="option"]').length;
        announcement.value = count
            ? `${count} result${count > 1 ? "s" : ""} available. Use the up and down arrow keys, then Enter.`
            : "No results.";
    }, 120);
});
// A group marked searchOnly (a long list, such as the reports of every site) shows once the person types.
const prepared = computed(() =>
    props.groups
        .filter((group) => group.items.length && !(group.searchOnly && !searchTerm.value.trim()))
        .map(({ searchOnly, ...group }) => ({ ...group, items: group.items.map(go) })),
);
const hints = [
    { keys: ["↑", "↓"], label: "move" },
    { keys: ["Enter"], label: "open" },
    { keys: ["Esc"], label: "close" },
    { keys: ["/"], label: "filter", more: true },
    { keys: ["[", "]"], label: "period", more: true },
    { keys: ["g", "s"], label: "sites", more: true },
];
</script>
<template>
    <UModal
        v-model:open="open"
        title="Command palette"
        description="Search sites, report sections, periods, settings and actions."
        :ui="{ overlay: 'z-50', content: 'z-50 palette-modal sm:max-w-[640px] top-[12vh] -translate-y-0 sm:top-[14vh]' }"
    >
        <template #content>
            <div ref="panel">
            <p class="sr-only" role="status" aria-live="polite">{{ announcement }}</p>
            <UCommandPalette
                v-model:search-term="searchTerm"
                loop
                :groups="prepared"
                :fuse="fuse"
                placeholder="Search a site, report, period, setting…"
                :close="{ onClick: () => (open = false), color: 'neutral', variant: 'ghost', size: 'sm' }"
                :ui="{
                    root: 'palette-root',
                    input: 'palette-input',
                    viewport: 'palette-viewport',
                    group: 'palette-group',
                    label: 'palette-label',
                    item: 'palette-item',
                    itemLeadingIcon: 'palette-icon',
                    itemLabelBase: 'palette-title',
                    itemLabelSuffix: 'palette-suffix',
                    itemDescription: 'palette-description',
                    empty: 'palette-empty',
                    footer: 'palette-footer',
                }"
            >
                <template #empty="{ searchTerm: term }">
                    <UEmpty
                        role="status"
                        variant="naked"
                        icon="i-tabler-search-off"
                        :title="`Nothing matches “${term}”.`"
                        description="Try a site name, a domain, “countries”, “7 days”, “retention” or “ChatGPT”."
                    />
                </template>
                <template #footer>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted">
                        <span v-for="hint in hints" :key="hint.label" class="flex items-center gap-1" :class="hint.more ? 'max-sm:hidden' : ''">
                            <UKbd v-for="key in hint.keys" :key="key" :value="key" size="sm" />
                            {{ hint.label }}
                        </span>
                    </div>
                </template>
            </UCommandPalette>
            </div>
        </template>
    </UModal>
</template>
