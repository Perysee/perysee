<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, ref } from "vue";
import ReportTrend from "./ReportTrend.vue";
import DateRange from "./DateRange.vue";
import ReportHeader from "./ReportHeader.vue";
import EmptyState from "./EmptyState.vue";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "exportUrl"]);
const columns = [{ accessorKey: "label", header: "Address not found" }, { accessorKey: "from", header: "Linked from" }, { accessorKey: "count", header: "Views" }];
const kind = ref("all");
const kinds = [{ value: "all", label: "All" }, { value: "internal", label: "From your site" }, { value: "external", label: "From elsewhere" }];
const internal = (source) => source.startsWith("/");
const matches = (row) => kind.value === "all" || (row.source !== "" && internal(row.source) === (kind.value === "internal"));
// One line per missing address, with every place that leads to it.
const rows = computed(() => {
    const pages = new Map();
    for (const row of props.report.rows.filter(matches)) {
        const page = pages.get(row.path) ?? { path: row.path, label: row.path === "(other)" ? "Other addresses" : row.path, count: 0, sources: [] };
        page.count += row.count;
        page.sources.push({ source: row.source, count: row.count, label: row.source || "Direct or unknown", href: row.source === "" ? null : internal(row.source) ? `https://${props.website.domain}${row.source}` : `https://${row.source}` });
        pages.set(row.path, page);
    }

    return [...pages.values()].map((page) => ({ ...page, from: page.sources.length > 1 ? `${page.sources[0].label} +${page.sources.length - 1}` : page.sources[0].label })).sort((a, b) => b.count - a.count);
});
const selected = ref(null);
const open = computed({ get: () => selected.value !== null, set: (value) => { if (!value) selected.value = null; } });
</script>
<template>
    <ReportHeader title="Broken links" :demo="website.is_demo" :meta="[website.domain, 'Pages not found, and where their links are']">
        <UButton v-if="report.rows.length" :href="exportUrl" external label="Export CSV" icon="i-tabler-download" color="neutral" variant="outline" size="sm" />
    </ReportHeader>
    <div class="legacy-body">
        <div class="mb-4"><DateRange :period="period" :today="today" :timezone="website.timezone" /></div>
        <template v-if="!report.rows.length">
            <EmptyState
                title="No page was missing in this period"
                :description="website.track_404 ? 'A page is counted when it says it is not found. Its link appears here with it.' : 'Turn on “Pages not found” in the tracking setup of this site to count them.'"
                icon="i-tabler-unlink"
            />
            <div v-if="!website.track_404 && siteLinks.tracking" class="mt-4 flex justify-center">
                <UButton :to="siteLinks.tracking" label="Tracking setup" color="neutral" variant="outline" size="sm" />
            </div>
        </template>
        <template v-else>
            <ReportTrend :report="report" metric="views" title="Views of pages not found" />
            <UCard :ui="{ body: 'p-0 sm:p-0' }">
                <template #header>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-sm font-medium">{{ rows.length }} {{ rows.length === 1 ? "address" : "addresses" }}</h2>
                        <UTabs v-model="kind" :items="kinds" :content="false" size="xs" color="neutral" />
                    </div>
                </template>
                <UTable :data="rows" :columns="columns" class="wide-table" @select="(event, row) => (selected = row.original)" />
            </UCard>
        </template>
    </div>
    <USlideover v-model:open="open" :title="selected?.label" description="The places that lead to this address.">
        <template #body>
            <ul v-if="selected" class="divide-y divide-default">
                <li v-for="source in selected.sources" :key="source.source" class="flex items-center justify-between gap-3 py-3">
                    <a v-if="source.href" :href="source.href" target="_blank" rel="noopener noreferrer" class="min-w-0 break-all underline">{{ source.label }}</a>
                    <span v-else class="text-muted">{{ source.label }}</span>
                    <span class="tabular-nums">{{ source.count }}</span>
                </li>
            </ul>
        </template>
    </USlideover>
</template>
