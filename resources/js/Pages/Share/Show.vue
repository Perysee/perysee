<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
// Public, read-only report. This page deliberately does not use WorkspaceLayout or ReportPage: it only knows the
// props listed below, which the server builds from the share link alone. Anything else is ignored.
import { computed, onMounted } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import StepChart from "../../Components/ui/StepChart.vue";
import SectionTitle from "../../Components/ui/SectionTitle.vue";
import StatStrip from "../../Components/ui/StatStrip.vue";
import BreakdownTable from "../../Components/BreakdownTable.vue";
import DateRange from "../../Components/DateRange.vue";
import ColorModeButton from "../../Components/ColorModeButton.vue";
import BrandLogo from "../../Components/BrandLogo.vue";
import { applyBrand } from "../../branding.mjs";
import { queryUrl } from "../../interface-query.mjs";
const props = defineProps({
    site: { type: Object, required: true },
    sections: { type: Array, default: () => [] },
    period: { type: Object, required: true },
    today: { type: String, required: true },
    report: { type: Object, default: null },
    series: { type: Array, default: () => [] },
    dimensionOptions: { type: Array, default: () => [] },
    dimension: { type: String, default: null },
    dimensionReport: { type: Object, default: null },
});
const page = usePage();
// The brand of the shared site, if a module gives it one: name of the tab, accent and icon.
onMounted(() => applyBrand(page.props.branding, page.props.assets.favicon));
const format = (value) => (value === null ? "—" : new Intl.NumberFormat("en").format(value));
const strip = computed(() => [
    { key: "pageviews", label: "Pageviews", value: format(props.report.totals.pageviews), active: true },
    { key: "sessions", label: "Sessions started", value: format(props.report.totals.sessions) },
    { key: "custom_events", label: "Custom events", value: format(props.report.totals.custom_events) },
]);
const labels = { entry_path: "Entry pages", exit_path: "Exit pages", path: "Pages", source: "Sources", campaign: "Campaigns", device: "Devices", device_brand: "Brands", browser: "Browsers", country: "Countries", event: "Events" };
const metric = computed(() => (props.report ? "pageviews" : props.dimension === "event" ? "custom_events" : "pageviews"));
const chartDates = computed(() => chartSeries.value.map((point) => point.date ?? point.label));
const chartValues = computed(() => chartSeries.value.map((point) => point[metric.value] ?? null));
const chartSeries = computed(() => (props.dimensionReport && !props.report ? props.dimensionReport.series : props.series));
const choose = (dimension) =>
    router.get(queryUrl(page.props.currentUrl, { from: props.period.from, to: props.period.to, dimension }), {}, { preserveScroll: true });
const freshness = computed(() =>
    props.report?.freshness?.aggregated_at
        ? new Intl.DateTimeFormat("en", { month: "short", day: "numeric", hour: "2-digit", minute: "2-digit", timeZone: props.site.timezone }).format(new Date(props.report.freshness.aggregated_at))
        : null,
);
</script>
<template>
    <UApp>
        <div class="share-shell min-h-screen text-default">
            <div class="sheet share-sheet">
                <header class="sheet-head share-head">
                    <BrandLogo :link="false" />
                    <div class="titles">
                        <h1>{{ site.name }}</h1>
                        <p class="sub">{{ site.domain }}</p>
                    </div>
                    <div class="actions">
                        <span class="share-badge"><UIcon name="i-tabler-eye" aria-hidden="true" />Shared view, read-only</span>
                        <DateRange :period="period" :today="today" :timezone="site.timezone" band />
                        <ColorModeButton />
                    </div>
                </header>
                <StatStrip v-if="report" :items="strip" />
                <section v-if="chartSeries.length" class="sect" :class="{ 'is-last': !dimensionOptions.length }" aria-label="Traffic per day">
                    <SectionTitle :title="`${metric === 'custom_events' ? 'Events' : 'Pageviews'} per day`" :meta="freshness ? `consolidated ${freshness} (${site.timezone})` : ''" />
                    <StepChart :dates="chartDates" :values="chartValues" :unit="metric === 'custom_events' ? 'events' : 'views'" :singular="metric === 'custom_events' ? 'event' : 'view'" label="Traffic per day" />
                </section>
                <section v-if="dimensionOptions.length" class="sect is-last" aria-label="Reports">
                    <UTabs :model-value="dimension" :items="dimensionOptions.map((value) => ({ value, label: labels[value] || value }))" aria-label="Reports" :content="false" color="neutral" size="sm" class="items-start" :ui="{ list: 'rounded-full w-auto', indicator: 'rounded-full', trigger: 'rounded-full px-3.5' }" @update:model-value="choose" />
                    <BreakdownTable v-if="dimensionReport" :rows="dimensionReport.data" :total="dimensionReport.total" :type="dimension" />
                </section>
            </div>
        </div>
    </UApp>
</template>
