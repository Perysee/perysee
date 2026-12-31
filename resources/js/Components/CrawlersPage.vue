<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed } from "vue";
import EmptyState from "./EmptyState.vue";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import StatStrip from "./ui/StatStrip.vue";
import RankList from "./ui/RankList.vue";
import Delta from "./ui/Delta.vue";
import TrendSection from "./TrendSection.vue";
import { changeOf, count } from "../format.mjs";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "exportUrl"]);
const name = (path) => (path === "(other)" ? "Other pages" : path);
const strip = computed(() => [
    { key: "hits", label: "Pages fetched", value: count(props.report.total), change: changeOf(props.report.total, props.report.previous), active: true },
    { key: "bots", label: "Robots", value: count(props.report.bots.length) },
    { key: "pages", label: "Pages read", value: count(props.report.pages.length) },
]);
import ReportTable from "./ui/ReportTable.vue";
const botColumns = [
    { accessorKey: "bot", header: "Robot" },
    { accessorKey: "hits", header: "Fetches", num: true },
    { accessorKey: "pages", header: "Pages", num: true, plain: true },
    { id: "change", header: "Change", num: true },
];
</script>
<template>
    <ReportFrame title="AI crawlers" :period="period" :today="today" :site-links="siteLinks" :filter="false" :exportable="false" :export-href="report.bots.length ? exportUrl : null" :single="!report.bots.length">
        <template #main>
            <section v-if="!report.bots.length" class="sect is-last">
                <EmptyState title="No AI robot in this period" description="These robots run no script, so the Perysee plugin for WordPress recognises them on the server. Connect the site from the plugin to count them." icon="i-tabler-robot" />
            </section>
            <template v-else>
                <StatStrip :items="strip" />
                <TrendSection title="Pages fetched per day" :series="report.series" :previous="report.before" unit="fetches" singular="fetch" />
                <section class="sect is-last" aria-label="Robots">
                    <SectionTitle title="Robots" />
                    <ReportTable  :rows="report.bots" :columns="botColumns">
                        <template #hits-cell="{ row }">{{ count(row.original.hits) }}</template>
                        <template #pages-cell="{ row }">{{ count(row.original.pages) }}</template>
                        <template #change-cell="{ row }"><Delta :value="changeOf(row.original.hits, row.original.previous)" /></template>
                    </ReportTable>
                </section>
            </template>
        </template>
        <template #side>
            <section class="sect is-first" aria-label="Pages they read">
                <SectionTitle title="Pages they read" meta="fetches" />
                <RankList :rows="report.pages.slice(0, 10).map((row) => ({ label: name(row.path), value: row.hits }))" />
            </section>
            <section class="sect" aria-label="What is counted">
                <SectionTitle title="What is counted" />
                <p class="text-sm text-muted">Fetches seen by WordPress. A page served by a cache before WordPress runs is not counted, so these figures are a minimum.</p>
            </section>
        </template>
    </ReportFrame>
</template>
