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
import { router, usePage } from "@inertiajs/vue3";
import { queryUrl, reportFilters, selectFilter } from "../interface-query.mjs";
import { describeClient } from "../client-labels.mjs";
import { count } from "../format.mjs";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import StepChart from "./ui/StepChart.vue";
import RankList from "./ui/RankList.vue";

// The reports that rank one dimension: the pages people read (popular, entry, exit) and the devices they read on
// (types, brands, browsers). A row filters the whole report on its value.
const props = defineProps(["website", "siteLinks", "section", "report", "period", "today", "dimension", "dimensionReport", "technologyCoverage", "comparison", "bounce"]);
const page = usePage();
const tabs = computed(() =>
    props.section === "pages"
        ? [{ key: "path", label: "Popular" }, { key: "entry_path", label: "Entry" }, { key: "exit_path", label: "Exit" }]
        : [{ key: "device", label: "Device types" }, { key: "device_brand", label: "Brands" }, { key: "browser", label: "Browsers" }],
);
const base = computed(() => (props.section === "pages" ? props.siteLinks.pages : props.siteLinks.devices));
const sessionDimension = computed(() => ["entry_path", "exit_path"].includes(props.dimension));
const unit = computed(() => (sessionDimension.value ? "sessions" : "views"));
const title = computed(() => ({ path: "Popular pages", entry_path: "Entry pages", exit_path: "Exit pages", device: "Device types", device_brand: "Brands", browser: "Browsers" })[props.dimension] ?? "Report");
const notice = computed(() => {
    if (!sessionDimension.value) return null;
    if (props.report.totals.sessions === null) return "Entry and exit pages need sessions mode. In pageviews mode, visits have no identifier, so where they begin and end is not known.";
    if (Object.keys(props.period.filters || {}).length) return "Entry and exit pages cannot be cross-filtered. Remove the filters to see them.";

    return null;
});
const selected = computed(() => reportFilters(page.url).filters?.[props.dimension]?.[0] ?? null);
const query = computed(() => ({ from: props.period.from, to: props.period.to, ...reportFilters(page.url), dimension: props.section === "pages" && props.dimension === "path" ? null : props.dimension }));
const total = computed(() => Math.max(1, props.dimensionReport.total ?? props.dimensionReport.data.reduce((sum, row) => sum + row.count, 0)));
const rows = computed(() =>
    props.dimensionReport.data.map((row) => ({
        key: row.value,
        label: props.section === "devices" ? describeClient(props.dimension, row.value).label : row.value,
        value: row.count,
        change: row.change ?? null,
        extra: props.dimension === "entry_path" && props.bounce?.entries?.[row.value] !== undefined ? `${props.bounce.entries[row.value]} % bounce` : null,
        share: Math.round((row.count / total.value) * 1000) / 10,
        href: queryUrl(base.value, { ...query.value, ...selectFilter(page.url, props.dimension, row.value) }),
    })),
);
const series = computed(() => props.dimensionReport.series ?? []);
const dates = computed(() => series.value.map((point) => point.date ?? point.label));
const metric = computed(() => (sessionDimension.value ? "sessions" : "pageviews"));
const values = computed(() => series.value.map((point) => point[metric.value]));
const pick = (key) => router.get(queryUrl(base.value, { ...reportFilters(page.url), from: props.period.from, to: props.period.to, dimension: key === "path" ? null : key, value: null }));
const coverage = computed(() => props.technologyCoverage?.[props.dimension] ?? null);
</script>
<template>
    <ReportFrame single :title="section === 'pages' ? 'Pages' : 'Devices'" :period="period" :today="today" :site-links="siteLinks" :active-dimension="dimension" :export-dimension="dimension">
        <template #main>
            <div class="px-5 pt-4"><UTabs :model-value="dimension" :items="tabs" value-key="key" :aria-label="section === 'pages' ? 'Kind of page' : 'Kind of device'" :content="false" color="neutral" size="sm" class="items-start" :ui="{ list: 'rounded-full w-auto', indicator: 'rounded-full', trigger: 'rounded-full px-3.5' }" @update:model-value="pick" /></div>
            <div v-if="notice" class="notice" role="status">{{ notice }}</div>
            <div v-if="report.freshness?.pending" class="notice" role="status"><b>Consolidation pending.</b> New events are waiting for the next consolidation. Reports are incomplete until it finishes.</div>
            <section v-if="!notice" class="sect" :class="{ 'is-first': false }" :aria-label="title">
                <SectionTitle :title="title" :meta="`${unit} · ${dimensionReport.distinct_values ?? rows.length} ${rows.length === 1 ? 'value' : 'values'}`" />
                <RankList :rows="rows.map((row) => ({ ...row, action: selected === row.key ? 'Selected' : 'Filter' }))" :empty="`No ${unit} measured in this period.`" />
                <p v-if="coverage !== null && section === 'devices'" class="gr-note">{{ count(coverage) }} pageviews carry this information.</p>
            </section>
            <section v-if="!notice && values.some((value) => value !== null)" class="sect is-last" :aria-label="`${metric} per day`">
                <SectionTitle :title="`${sessionDimension ? 'Sessions' : 'Pageviews'} per day`" :meta="selected ? `for ${selected}` : ''" />
                <StepChart :dates="dates" :values="values" :unit="unit" :singular="sessionDimension ? 'session' : 'view'" :label="`${title} per day`" />
            </section>
        </template>
    </ReportFrame>
</template>
