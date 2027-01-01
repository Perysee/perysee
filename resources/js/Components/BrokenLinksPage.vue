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
import EmptyState from "./EmptyState.vue";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import StatStrip from "./ui/StatStrip.vue";
import RankList from "./ui/RankList.vue";
import TrendSection from "./TrendSection.vue";
import { changeOf, count } from "../format.mjs";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "exportUrl"]);
const kind = ref("all");
const kinds = [{ value: "all", label: "All" }, { value: "internal", label: "Your site" }, { value: "external", label: "Elsewhere" }];
const internal = (source) => source.startsWith("/");
const matches = (row) => kind.value === "all" || (row.source !== "" && internal(row.source) === (kind.value === "internal"));
const name = (path) => (path === "(other)" ? "Other addresses" : path);
// One line per missing address, with every place that leads to it.
const rows = computed(() => {
    const pages = new Map();
    for (const row of props.report.rows.filter(matches)) {
        const page = pages.get(row.path) ?? { path: row.path, label: name(row.path), count: 0, sources: [] };
        page.count += row.count;
        page.sources.push({ source: row.source, count: row.count, label: row.source || "Direct or unknown", href: row.source === "" ? null : internal(row.source) ? `https://${props.website.domain}${row.source}` : `https://${row.source}` });
        pages.set(row.path, page);
    }

    return [...pages.values()].map((page) => ({ ...page, from: page.sources.length > 1 ? `${page.sources[0].label} +${page.sources.length - 1}` : page.sources[0].label })).sort((a, b) => b.count - a.count);
});
const sources = computed(() => {
    const totals = new Map();
    for (const row of props.report.rows) totals.set(row.source || "Direct or unknown", (totals.get(row.source || "Direct or unknown") ?? 0) + row.count);

    return [...totals].map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value).slice(0, 8);
});
const strip = computed(() => [
    { key: "views", label: "Views of missing pages", value: count(props.report.total), change: changeOf(props.report.total, props.report.previous), inverse: true, active: true },
    { key: "addresses", label: "Addresses", value: count(new Set(props.report.rows.map((row) => row.path)).size) },
    { key: "internal", label: "Links on your site", value: count(props.report.rows.filter((row) => internal(row.source)).length) },
]);
const selected = ref(null);
const open = computed({ get: () => selected.value !== null, set: (value) => { if (!value) selected.value = null; } });
import ReportTable from "./ui/ReportTable.vue";
const linkColumns = [
    { accessorKey: "label", header: "Address" },
    { accessorKey: "from", header: "Linked from", td: "break-all text-muted" },
    { accessorKey: "count", header: "Views", num: true },
];
</script>
<template>
    <ReportFrame title="Broken links" :period="period" :today="today" :site-links="siteLinks" :filter="false" :exportable="false" :export-href="report.rows.length ? exportUrl : null" :single="!report.rows.length">
        <template #main>
            <section v-if="!report.rows.length" class="sect is-last">
                <EmptyState title="No page was missing in this period" :description="website.track_404 ? 'A page is counted when it says it is not found. Its link appears here with it.' : 'Turn on “Pages not found” in the tracking setup of this site to count them.'" icon="i-tabler-unlink" />
                <div v-if="!website.track_404 && siteLinks.tracking" class="mt-4 flex justify-center">
                    <UButton :to="siteLinks.tracking" label="Tracking setup" color="neutral" variant="outline" size="sm" />
                </div>
            </section>
            <template v-else>
                <StatStrip :items="strip" />
                <TrendSection title="Views of missing pages per day" :series="report.series" :previous="report.before" unit="views" singular="view" />
                <section class="sect is-last" aria-label="Missing addresses">
                    <SectionTitle title="Missing addresses">
                        <template #actions><UTabs v-model="kind" :items="kinds" :content="false" size="xs" color="neutral" /></template>
                    </SectionTitle>
                    <ReportTable  v-if="rows.length" :rows="rows" :columns="linkColumns" @select="(event, row) => (selected = row.original)">
                        <template #label-cell="{ row }"><UButton color="neutral" variant="link" class="p-0 text-left text-default break-all whitespace-normal" :label="row.original.label" :ui="{ label: 'whitespace-normal break-all' }" /></template>
                        <template #count-cell="{ row }">{{ count(row.original.count) }}</template>
                    </ReportTable>
                    <p v-else class="rank-empty">No link of this kind in this period.</p>
                </section>
            </template>
        </template>
        <template #side>
            <section class="sect is-first" aria-label="Where the links are">
                <SectionTitle title="Where the links are" meta="views" />
                <RankList :rows="sources" />
            </section>
            <section class="sect" aria-label="Repair them">
                <SectionTitle title="Repair them" />
                <p class="text-sm text-muted">Correct the link on the page that holds it, or redirect the old address to the page that replaced it.</p>
            </section>
        </template>
        <USlideover v-model:open="open" :title="selected?.label" description="The places that lead to this address.">
            <template #body>
                <ul v-if="selected" class="divide-y divide-default">
                    <li v-for="source in selected.sources" :key="source.source" class="flex items-center justify-between gap-3 py-3 text-sm">
                        <a v-if="source.href" :href="source.href" target="_blank" rel="noopener noreferrer" class="min-w-0 break-all underline">{{ source.label }}</a>
                        <span v-else class="text-muted">{{ source.label }}</span>
                        <span class="tabular-nums">{{ source.count }}</span>
                    </li>
                </ul>
            </template>
        </USlideover>
    </ReportFrame>
</template>
