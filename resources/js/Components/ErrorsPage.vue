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
import { router } from "@inertiajs/vue3";
import ReportTrend from "./ReportTrend.vue";
import DateRange from "./DateRange.vue";
import ReportHeader from "./ReportHeader.vue";
import EmptyState from "./EmptyState.vue";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "resolveUrl", "exportUrl"]);
const columns = [{ accessorKey: "message", header: "Error" }, { accessorKey: "where", header: "Page" }, { accessorKey: "browsers", header: "Browsers" }, { accessorKey: "first", header: "First seen" }, { accessorKey: "last", header: "Last seen" }, { accessorKey: "count", header: "Times" }];
const showResolved = ref(false);
const resolvedCount = computed(() => props.report.rows.filter((row) => row.resolved).length);
const rows = computed(() => props.report.rows.filter((row) => showResolved.value || !row.resolved).map((row) => ({
    ...row,
    message: row.message === "(other)" ? "Other errors" : row.message,
    where: row.pages > 1 ? `${row.page} +${row.pages - 1}` : row.page,
    browsers: row.browsers.join(", "),
})));
const hash = ref(null);
const selected = computed(() => props.report.rows.find((row) => row.hash === hash.value) ?? null);
const open = computed({ get: () => selected.value !== null, set: (value) => { if (!value) hash.value = null; } });
const resolve = () => router.post(props.resolveUrl, { hash: hash.value }, { preserveScroll: true, onSuccess: () => (hash.value = null) });
</script>
<template>
    <ReportHeader title="Errors" :demo="website.is_demo" :meta="[website.domain, 'JavaScript errors your visitors met']">
        <UButton v-if="report.rows.length" :href="exportUrl" external label="Export CSV" icon="i-tabler-download" color="neutral" variant="outline" size="sm" />
    </ReportHeader>
    <div class="legacy-body">
        <div class="mb-4"><DateRange :period="period" :today="today" :timezone="website.timezone" /></div>
        <template v-if="!report.rows.length">
            <EmptyState
                title="No error in this period"
                :description="website.track_errors ? 'An error of a page appears here with its message, its place in the code and the browsers that met it.' : 'Turn on “JavaScript errors” in the settings of this site to count them.'"
                icon="i-tabler-bug"
            />
            <div v-if="!website.track_errors && siteLinks.edit" class="mt-4 flex justify-center">
                <UButton :to="siteLinks.edit" label="Site settings" color="neutral" variant="outline" size="sm" />
            </div>
        </template>
        <template v-else>
            <ReportTrend :report="report" metric="errors" title="Errors met by your visitors" />
            <UCard :ui="{ body: 'p-0 sm:p-0' }">
                <template #header>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-sm font-medium">{{ rows.length }} {{ rows.length === 1 ? "error" : "errors" }} listed</h2>
                        <USwitch v-if="resolvedCount" v-model="showResolved" size="sm" :label="`Show ${resolvedCount} resolved`" />
                    </div>
                </template>
                <UTable :data="rows" :columns="columns" class="wide-table" @select="(event, row) => (hash = row.original.hash)">
                    <template #message-cell="{ row }">
                        <code class="whitespace-normal">{{ row.original.message }}</code>
                        <UBadge v-if="row.original.resolved" label="Resolved" color="success" variant="subtle" size="sm" class="ml-2" />
                        <UBadge v-else-if="row.original.new" label="New" color="error" variant="subtle" size="sm" class="ml-2" />
                        <span v-if="row.original.source" class="block text-xs text-muted">{{ row.original.source }}</span>
                    </template>
                </UTable>
            </UCard>
        </template>
    </div>
    <USlideover v-model:open="open" title="Error" :description="selected?.source || 'Unknown place in the code'">
        <template #body>
            <div v-if="selected" class="space-y-6">
                <code class="block whitespace-pre-wrap break-words">{{ selected.message }}</code>
                <section v-for="group in [{ title: 'Pages', rows: selected.pageCounts, key: 'path' }, { title: 'Browsers', rows: selected.browserCounts, key: 'browser' }]" :key="group.title">
                    <h3 class="text-sm font-medium mb-1">{{ group.title }}</h3>
                    <ul class="divide-y divide-default">
                        <li v-for="item in group.rows" :key="item[group.key]" class="flex justify-between gap-3 py-2 text-sm">
                            <span class="min-w-0 break-all">{{ item[group.key] }}</span>
                            <span class="tabular-nums">{{ item.count }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </template>
        <template v-if="resolveUrl && selected && !selected.resolved" #footer>
            <div class="flex flex-wrap items-center gap-3">
                <UButton label="Mark as resolved" icon="i-tabler-check" @click="resolve" />
                <span class="text-xs text-muted">It comes back if it happens again.</span>
            </div>
        </template>
    </USlideover>
</template>
