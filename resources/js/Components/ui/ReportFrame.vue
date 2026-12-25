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
import { queryUrl, reportFilters } from "../../interface-query.mjs";
import { periodSummary, presetOf } from "../../shell-nav.mjs";
import PageHeader from "./PageHeader.vue";
import FilterBar from "../FilterBar.vue";

// The frame every report of a site shares: the header with the period and the filter, the active filters, then the
// sheet in two columns. A period is chosen by its preset; the comparison with the period before stays on.
const props = defineProps({
    title: { type: String, required: true },
    period: { type: Object, required: true },
    today: { type: String, default: () => new Date().toISOString().slice(0, 10) },
    siteLinks: { type: Object, required: true },
    single: { type: Boolean, default: false },
    periods: { type: Boolean, default: true },
    filter: { type: Boolean, default: true },
    activeDimension: { type: String, default: null },
    // The dimension of the CSV export: the table of a section, or the daily series when left out.
    exportDimension: { type: String, default: null },
    exportable: { type: Boolean, default: true },
    // The CSV of a report that has its own export, instead of the figures of the site.
    exportHref: { type: String, default: null },
    // Added after the period in the subtitle, e.g. the steps of a funnel.
    detail: { type: String, default: "" },
});
const page = usePage();
const active = computed(() => presetOf(props.period, props.today));
const comparing = computed(() => props.period.compare === "previous");
const summary = computed(() => periodSummary(props.period, comparing.value) + (props.detail ? `, ${props.detail}` : ""));
const exportUrl = computed(() => props.exportHref ?? (props.exportable && props.siteLinks.export ? queryUrl(props.siteLinks.export, { ...reportFilters(page.url), from: props.period.from, to: props.period.to, ...(props.exportDimension ? { dimension: props.exportDimension } : {}) }) : null));
function pick(key) {
    const current = reportFilters(page.url);
    router.get(queryUrl(page.props.currentUrl ?? page.url, { ...current, period: key, from: null, to: null, compare: comparing.value ? "previous" : current.compare }), {}, { preserveScroll: true, preserveState: true });
}
</script>
<template>
    <div class="report">
        <PageHeader :title="title" :subtitle="summary" :period="active" :periods="periods" @period="pick">
            <template #actions>
                <a v-if="exportUrl" class="sheet-export" :href="exportUrl" download :title="exportDimension ? 'Export this table as CSV' : 'Export the daily figures as CSV'">CSV</a>
                <FilterBar v-if="filter" part="button" :period="period" :site-links="siteLinks" :active-dimension="activeDimension" />
            </template>
        </PageHeader>
        <FilterBar v-if="filter" part="chips" :period="period" :site-links="siteLinks" :active-dimension="activeDimension" />
        <div class="sheet-body" :class="{ 'is-single': single }">
            <div class="col-main"><slot name="main" /></div>
            <aside v-if="!single" class="col-side"><slot name="side" /></aside>
            <slot />
        </div>
    </div>
</template>
