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
import EmptyState from "./EmptyState.vue";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import StatStrip from "./ui/StatStrip.vue";
import RankList from "./ui/RankList.vue";
import TrendSection from "./TrendSection.vue";
import { changeOf, count } from "../format.mjs";
import { dayLabel } from "../charts/step-option.mjs";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "resolveUrl", "exportUrl"]);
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
const ranked = (key, list) => {
    const totals = new Map();
    for (const row of props.report.rows) for (const item of row[list]) totals.set(item[key], (totals.get(item[key]) ?? 0) + item.count);

    return [...totals].map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value).slice(0, 5);
};
const strip = computed(() => [
    { key: "times", label: "Times met", value: count(props.report.total), change: changeOf(props.report.total, props.report.previous), inverse: true, active: true },
    { key: "errors", label: "Different errors", value: count(props.report.rows.length) },
    { key: "new", label: "New in this period", value: count(props.report.rows.filter((row) => row.new && !row.resolved).length) },
]);
const columns = computed(() => [
    { accessorKey: "message", header: "Error" },
    { accessorKey: "where", header: "Page", meta: { class: { th: "max-sm:hidden", td: "max-sm:hidden break-all text-muted" } } },
    { accessorKey: "last", header: "Last seen", cell: ({ row }) => dayLabel(row.original.last), meta: { class: { th: "max-sm:hidden", td: "max-sm:hidden whitespace-nowrap text-muted" } } },
    { accessorKey: "count", header: "Times", cell: ({ row }) => count(row.original.count), meta: { class: { th: 'text-end', td: 'text-end tabular-nums' } } },
]);
</script>
<template>
    <ReportFrame title="Errors" :period="period" :today="today" :site-links="siteLinks" :filter="false" :exportable="false" :export-href="report.rows.length ? exportUrl : null" :single="!report.rows.length">
        <template #main>
            <section v-if="!report.rows.length" class="sect is-last">
                <EmptyState title="No error in this period" :description="website.track_errors ? 'An error of a page appears here with its message, its place in the code and the browsers that met it.' : 'Turn on “JavaScript errors” in the settings of this site to count them.'" icon="i-tabler-bug" />
                <div v-if="!website.track_errors && siteLinks.edit" class="mt-4 flex justify-center">
                    <UButton :to="siteLinks.edit" label="Site settings" color="neutral" variant="outline" size="sm" />
                </div>
            </section>
            <template v-else>
                <StatStrip :items="strip" />
                <TrendSection title="Errors per day" :series="report.series" :previous="report.before" unit="errors" singular="error" />
                <section class="sect is-last" aria-label="All errors">
                    <SectionTitle title="All errors" meta="click to see details">
                        <template #actions><USwitch v-if="resolvedCount" v-model="showResolved" size="sm" :label="`Show ${resolvedCount} resolved`" /></template>
                    </SectionTitle>
                    <UTable v-if="rows.length" :data="rows" :columns="columns" :ui="{ th: 'px-0 pe-4 py-2.5 text-[13px] font-normal text-muted', td: 'px-0 pe-4 py-2.5 text-sm text-default whitespace-normal', separator: 'bg-(--ui-border-muted)', tbody: 'divide-(--ui-border-muted)' }" @select="(event, row) => (hash = row.original.hash)">
                        <template #message-cell="{ row }"><code class="break-words">{{ row.original.message }}</code>
                            <UBadge v-if="row.original.resolved" label="Resolved" color="success" variant="subtle" size="sm" class="ml-2" />
                            <UBadge v-else-if="row.original.new" label="New" color="error" variant="subtle" size="sm" class="ml-2" />
                            <span v-if="row.original.source" class="block text-xs text-muted">{{ row.original.source }}</span></template>
                    </UTable>
                    <p v-else class="rank-empty">Every error of this period is resolved.</p>
                </section>
            </template>
        </template>
        <template #side>
            <section class="sect is-first" aria-label="Browsers">
                <SectionTitle title="Browsers" meta="times" />
                <RankList :rows="ranked('browser', 'browserCounts')" />
            </section>
            <section class="sect" aria-label="Pages">
                <SectionTitle title="Pages" meta="times" />
                <RankList :rows="ranked('path', 'pageCounts')" />
            </section>
        </template>
        <USlideover v-model:open="open" title="Error" :description="selected?.source || 'Unknown place in the code'">
            <template #body>
                <div v-if="selected" class="space-y-6">
                    <code class="block whitespace-pre-wrap break-words">{{ selected.message }}</code>
                        <p class="text-sm text-muted">First seen {{ dayLabel(selected.first) }}, last seen {{ dayLabel(selected.last) }}.</p>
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
    </ReportFrame>
</template>
