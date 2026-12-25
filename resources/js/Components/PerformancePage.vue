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
import DateRange from "./DateRange.vue";
import ReportHeader from "./ReportHeader.vue";
import EmptyState from "./EmptyState.vue";
import Trend from "./Home/Trend.vue";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "exportUrl"]);
const METRICS = [
    { key: "lcp", label: "Loading", help: "Largest Contentful Paint: good up to 2.5 s", tip: "Shrink the largest image or text block of the page and load it first." },
    { key: "inp", label: "Reaction", help: "Interaction to Next Paint: good up to 200 ms", tip: "Do less JavaScript work when the visitor taps or types." },
    { key: "cls", label: "Stability", help: "Cumulative Layout Shift: good up to 0.1", tip: "Give images, ads and embeds a fixed size so the page stops jumping." },
];
const RATINGS = { good: { label: "Good", color: "success" }, improve: { label: "To improve", color: "warning" }, poor: { label: "Poor", color: "error" } };
const columns = [{ accessorKey: "path", header: "Page" }, ...METRICS.map((metric) => ({ accessorKey: metric.key, header: metric.label })), { accessorKey: "views", header: "Views measured" }];
const change = (key) => (props.report.all[key] && props.report.previous[key] ? props.report.all[key].good - props.report.previous[key].good : null);
const trend = (key) => props.report.series.map((point) => ({ pageviews: point[key] }));
const rows = computed(() => props.report.rows.map((row) => ({ ...row, path: row.path === "(other)" ? "Other pages" : row.path })));
</script>
<template>
    <ReportHeader title="Performance" :demo="website.is_demo" :meta="[website.domain, 'Web Vitals on the devices of your visitors']">
        <UButton v-if="report.rows.length" :href="exportUrl" external label="Export CSV" icon="i-tabler-download" color="neutral" variant="outline" size="sm" />
    </ReportHeader>
    <div class="legacy-body">
        <div class="mb-4"><DateRange :period="period" :today="today" :timezone="website.timezone" /></div>
        <template v-if="!report.rows.length">
            <EmptyState
                title="Nothing measured in this period"
                :description="website.track_vitals ? 'A page view is measured when the visitor leaves the page, in browsers that can measure it.' : 'Turn on “Performance” in the settings of this site to measure it.'"
                icon="i-tabler-gauge"
            />
            <div v-if="!website.track_vitals && siteLinks.edit" class="mt-4 flex justify-center">
                <UButton :to="siteLinks.edit" label="Site settings" color="neutral" variant="outline" size="sm" />
            </div>
        </template>
        <template v-else>
            <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5">
                <div v-for="metric in METRICS" :key="metric.key" class="px-4 py-3 border border-default rounded-md" :title="metric.help">
                    <dt class="text-sm text-muted">{{ metric.label }}</dt>
                    <dd v-if="report.all[metric.key]" class="mt-1 flex items-center gap-2">
                        <span class="text-2xl font-medium tabular-nums">{{ report.all[metric.key].good }} %</span>
                        <UBadge v-bind="RATINGS[report.all[metric.key].rating]" variant="subtle" size="sm" />
                    </dd>
                    <dd v-else class="mt-1 text-muted text-sm">Not measured</dd>
                    <dd v-if="change(metric.key) !== null" class="text-xs text-muted">{{ change(metric.key) > 0 ? "+" : "" }}{{ change(metric.key) }} points on the period before</dd>
                    <dd v-if="report.all[metric.key] && report.series.length > 1" class="relative mt-2 h-18 overflow-hidden"><Trend :series="trend(metric.key)" :label="`${metric.label}, share of good page views per day`" /></dd>
                    <dd v-if="report.all[metric.key] && report.all[metric.key].rating !== 'good'" class="mt-2 text-xs">{{ metric.tip }}</dd>
                </div>
            </dl>
            <p class="text-sm text-muted mb-4">Share of page views that were good. A browser that cannot measure a value is left out of it, not counted as poor.</p>
            <UCard :ui="{ body: 'p-0 sm:p-0' }">
                <UTable :data="rows" :columns="columns" class="wide-table">
                    <template v-for="metric in METRICS" :key="metric.key" #[`${metric.key}-cell`]="{ row }">
                        <span v-if="row.original[metric.key]" class="inline-flex items-center gap-2 whitespace-nowrap">
                            <UBadge v-bind="RATINGS[row.original[metric.key].rating]" variant="subtle" size="sm" />
                            <span class="text-muted tabular-nums">{{ row.original[metric.key].good }} %</span>
                        </span>
                        <span v-else class="text-muted">—</span>
                    </template>
                </UTable>
            </UCard>
        </template>
    </div>
</template>
