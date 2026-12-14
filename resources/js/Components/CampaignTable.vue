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
import { queryUrl, selectFilter } from "../interface-query.mjs";
import { Link, usePage } from "@inertiajs/vue3";
const page=usePage();
const props = defineProps(["rows", "total", "reportUrl", "query"]);
const campaigns = computed(() =>
    props.rows.map((row) => {
        let campaign = {};
        try {
            campaign = JSON.parse(row.value) || {};
        } catch {}
        return {
            ...row,
            name: campaign.campaign || "Unnamed campaign",
            source: campaign.source || "Not set",
            medium: campaign.medium || "Not set",
        };
    }),
);
const leadingCount = computed(() =>
    Math.max(1, ...props.rows.map((row) => row.count)),
);
const columns = [
    { accessorKey: "name", header: "Campaign" },
    { accessorKey: "source", header: "Source" },
    { accessorKey: "medium", header: "Medium" },
    {
        accessorKey: "count",
        header: "Pageviews",
        meta: { class: { th: "text-right", td: "" } },
    },
    {
        id: "share",
        header: "Share",
        meta: { class: { th: "text-right", td: "text-right" } },
    },
];
</script>
<template>
    <UTable
        :data="campaigns"
        :columns="columns"
        :ui="{
            thead: 'border-b border-muted [&>tr]:after:hidden',
            th: 'h-9 py-0 px-4 first:ps-6 last:pe-6 font-mono text-[11px] text-dimmed font-normal lowercase',
            td: 'h-[52px] py-0 px-4 first:ps-6 last:pe-6 text-sm tabular-nums',
        }"
        ><template #empty
            ><EmptyState
                inset
                title="No campaigns measured"
                description="UTM-tagged pageviews will appear here."
                icon="i-tabler-speakerphone" /></template
        ><template #name-cell="{ row }"
            ><Link
                :href="queryUrl(reportUrl, { ...query, ...selectFilter(page.url, 'campaign', row.original.value) })"
                class="breakdown-label text-sm"
                ><span class="bar-content"
                    ><UIcon name="i-tabler-speakerphone" class="size-4 shrink-0" /><span>{{ row.original.name }}</span></span
                ></Link
            ></template
        ><template #count-cell="{ row }"
            ><span class="share-row"
                ><span class="share-bar" aria-hidden="true"><i :style="{ width: `${(row.original.count / leadingCount) * 100}%` }" /></span
                ><b>{{ new Intl.NumberFormat("en").format(row.original.count) }}</b></span
            ></template
        ><template #share-cell="{ row }"
            ><ShareValue :count="row.original.count" :total="total" /></template
    ></UTable>
    <p class="text-xs text-muted px-6 py-4 border-t border-default">
        {{ rows.length }} campaigns shown · only tagged pageviews
    </p>
</template>
