<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import ShareValue from "./ShareValue.vue";
import EmptyState from "./EmptyState.vue";
import { computed } from "vue";
import { usePage, router } from "@inertiajs/vue3";
import { queryUrl, selectFilter } from "../interface-query.mjs";
const props = defineProps({
    rows: { type: Array, default: () => [] },
    total: { type: Number, default: 0 },
    type: String,
    compact: Boolean,
    reportUrl: String,
    query: { type: Object, default: () => ({}) },
});
const page = usePage();
const monoLogos = ["chatgpt", "grok"];
const logoUrl = (logo) => `${page.props.assets.brands}/color/${logo}.svg`;
// Value, then the pageviews with their bar (the figure sits at the end of the bar, as drawn), then the share.
const columns = [
    {
        accessorKey: "value",
        header:
            {
                path: "Page",
                entry_path: "Entry page",
                exit_path: "Exit page",
                source: "Source",
                campaign: "Campaign",
                event: "Event",
                country: "Country",
                browser: "Browser family",
                device_brand: "Brand",
                device: "Device type",
            }[props.type] || "Value",
        meta: { class: { th: "w-[44%]", td: "w-[44%]" } },
    },
    {
        accessorKey: "count",
        header: props.type === "event" ? "Events" : ["entry_path", "exit_path"].includes(props.type) ? "Sessions" : "Pageviews",
        meta: { class: { th: "text-right", td: "" } },
    },
    {
        id: "share",
        header: "Share",
        meta: { class: { th: "text-right w-[90px]", td: "text-right whitespace-nowrap w-[90px]" } },
    },
];
const visible = computed(() =>
    props.compact ? props.rows.slice(0, 7) : props.rows,
);
function name(row) {
    if (props.type === "country" && /^[A-Z]{2}$/.test(row.value)) {
        try {
            return new Intl.DisplayNames(["en"], { type: "region" }).of(
                row.value,
            );
        } catch {}
    }
    if (props.type === "campaign") {
        try {
            const campaign = JSON.parse(row.value);
            return [
                campaign.campaign || "Untitled campaign",
                [campaign.source, campaign.medium].filter(Boolean).join(" / "),
            ]
                .filter(Boolean)
                .join(" · ");
        } catch {}
    }
    return row.label || row.value;
}
const leadingCount = computed(() =>
    Math.max(1, ...props.rows.map((row) => row.count)),
);
const share = (row) =>
    props.total ? Math.min(100, (row.count * 100) / props.total) : 0;
</script>
<template>
    <UTable
        :data="visible"
        :columns="columns"
        :ui="{
            thead: 'border-b border-muted [&>tr]:after:hidden',
            th: 'h-9 py-0 px-4 first:ps-6 last:pe-6 font-mono text-[11px] text-dimmed font-normal lowercase',
            td: 'h-[52px] py-0 px-4 first:ps-6 last:pe-6 text-sm tabular-nums',
            root: 'w-full',
        }"
    >
        <template #empty
            ><EmptyState
                inset
                title="No data for this selection"
                description="Adjust the period or filters, or check that the tracking snippet is installed."
        /></template>
        <template #value-cell="{ row }"
            ><component
                :is="reportUrl ? 'a' : 'span'"
                :href="
                    reportUrl
                        ? queryUrl(reportUrl, { ...query, ...selectFilter(page.url, type, row.original.value) })
                        : undefined
                "
                class="breakdown-label"
                :title="reportUrl ? 'Filter: ' + name(row.original) : undefined"
                @click="
                    (event) => {
                        if (!reportUrl) return;
                        event.preventDefault();
                        router.visit(
                            queryUrl(reportUrl, {
                                ...query,
                                ...selectFilter(page.url, type, row.original.value),
                            }),
                            { preserveState: true, preserveScroll: true },
                        );
                    }
                "
                ><span class="bar-content"
                ><img
                    v-if="type === 'source' && row.original.icon"
                    :src="logoUrl(row.original.icon)"
                    alt=""
                    class="source-logo"
                    :class="{ 'source-logo-mono': monoLogos.includes(row.original.icon) }"
                /><UIcon
                    v-else-if="type === 'source'"
                    name="i-tabler-world"
                    class="source-logo text-muted"
                /><img
                    v-else-if="['browser', 'device_brand'].includes(type) && row.original.logo"
                    :src="logoUrl(row.original.logo)"
                    alt=""
                    class="source-logo"
                /><UIcon
                    v-else-if="['browser', 'device_brand'].includes(type)"
                    :name="row.original.icon"
                    class="size-5 text-muted shrink-0"
                /><span>{{ name(row.original) }}</span></span
                ></component
            ></template
        >
        <template #count-cell="{ row }"
            ><span class="share-row"
                ><span class="share-bar" aria-hidden="true"><i :style="{ width: `${(row.original.count / leadingCount) * 100}%` }" /></span
                ><b>{{ new Intl.NumberFormat("en").format(row.original.count) }}</b></span
            ></template
        >
        <template #share-cell="{ row }"
            ><ShareValue :count="row.original.count" :total="total"
        /></template>
    </UTable>
    <div
        class="flex justify-between items-center gap-4 px-6 py-2 border-t border-default text-xs text-dimmed"
    >
        <span>{{
            compact
                ? `${visible.length} values`
                : `${visible.length} values shown, as a share of matching ${type === "event" ? "events" : ["entry_path", "exit_path"].includes(type) ? "sessions" : "pageviews"}`
        }}</span
        ><UButton
            v-if="compact && reportUrl"
            :to="queryUrl(reportUrl, query)"
            label="View report"
            size="xs"
            color="primary"
            variant="link"
        />
    </div>
</template>
