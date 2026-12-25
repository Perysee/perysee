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
import Trend from "./Home/Trend.vue";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import StatStrip from "./ui/StatStrip.vue";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "exportUrl"]);
const METRICS = [
    { key: "lcp", label: "Loading", help: "Largest Contentful Paint: good up to 2.5 s", tip: "Shrink the largest image or text block of the page and load it first." },
    { key: "inp", label: "Reaction", help: "Interaction to Next Paint: good up to 200 ms", tip: "Do less JavaScript work when the visitor taps or types." },
    { key: "cls", label: "Stability", help: "Cumulative Layout Shift: good up to 0.1", tip: "Give images, ads and embeds a fixed size so the page stops jumping." },
];
const RATINGS = { good: { label: "Good", color: "success" }, improve: { label: "To improve", color: "warning" }, poor: { label: "Poor", color: "error" } };
const change = (key) => (props.report.all[key] && props.report.previous[key] ? props.report.all[key].good - props.report.previous[key].good : null);
const trend = (key) => props.report.series.map((point) => ({ pageviews: point[key] }));
const rows = computed(() => props.report.rows.map((row) => ({ ...row, path: row.path === "(other)" ? "Other pages" : row.path })));
const strip = computed(() => METRICS.map((metric) => ({
    key: metric.key,
    label: `${metric.label}, good views`,
    value: props.report.all[metric.key] ? `${props.report.all[metric.key].good} %` : "—",
    note: change(metric.key) === null ? "" : `${change(metric.key) > 0 ? "+" : ""}${change(metric.key)} points on the period before`,
})));
const todo = computed(() => METRICS.filter((metric) => props.report.all[metric.key] && props.report.all[metric.key].rating !== "good"));
</script>
<template>
    <ReportFrame title="Performance" :period="period" :today="today" :site-links="siteLinks" :filter="false" :exportable="false" :export-href="report.rows.length ? exportUrl : null" :single="!report.rows.length">
        <template #main>
            <section v-if="!report.rows.length" class="sect is-last">
                <EmptyState title="Nothing measured in this period" :description="website.track_vitals ? 'A page view is measured when the visitor leaves the page, in browsers that can measure it.' : 'Turn on “Performance” in the settings of this site to measure it.'" icon="i-tabler-gauge" />
                <div v-if="!website.track_vitals && siteLinks.edit" class="mt-4 flex justify-center">
                    <UButton :to="siteLinks.edit" label="Site settings" color="neutral" variant="outline" size="sm" />
                </div>
            </section>
            <template v-else>
                <StatStrip :items="strip" />
                <section class="sect" aria-label="Good page views per day">
                    <SectionTitle title="Good page views per day" meta="share, per measure" />
                    <div class="grid sm:grid-cols-3 gap-6">
                        <div v-for="metric in METRICS" :key="metric.key" :title="metric.help">
                            <p class="flex items-center justify-between gap-2 text-sm"><span>{{ metric.label }}</span><UBadge v-if="report.all[metric.key]" v-bind="RATINGS[report.all[metric.key].rating]" variant="subtle" size="sm" /><span v-else class="text-muted">Not measured</span></p>
                            <div v-if="report.all[metric.key] && report.series.length > 1" class="relative mt-2 h-18 overflow-hidden"><Trend :series="trend(metric.key)" :label="`${metric.label}, share of good page views per day`" /></div>
                        </div>
                    </div>
                </section>
                <section class="sect is-last" aria-label="Pages">
                    <SectionTitle title="Pages" meta="worst first" />
                    <div class="overflow-x-auto">
                        <table class="dtable">
                            <thead><tr><th scope="col">Page</th><th v-for="metric in METRICS" :key="metric.key" scope="col">{{ metric.label }}</th><th scope="col" class="is-num">Views</th></tr></thead>
                            <tbody>
                                <tr v-for="row in rows" :key="row.path">
                                    <td class="break-all">{{ row.path }}</td>
                                    <td v-for="metric in METRICS" :key="metric.key">
                                        <span v-if="row[metric.key]" class="inline-flex items-center gap-2 whitespace-nowrap">
                                            <UBadge v-bind="RATINGS[row[metric.key].rating]" variant="subtle" size="sm" />
                                            <span class="text-muted tabular-nums">{{ row[metric.key].good }} %</span>
                                        </span>
                                        <span v-else class="text-muted">—</span>
                                    </td>
                                    <td class="is-num"><b>{{ row.views.toLocaleString("en-US") }}</b></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </template>
        <template #side>
            <section class="sect is-first" aria-label="What to improve">
                <SectionTitle title="What to improve" />
                <ul v-if="todo.length" class="space-y-4 text-sm">
                    <li v-for="metric in todo" :key="metric.key"><b class="block font-medium">{{ metric.label }}</b><span class="text-muted">{{ metric.tip }}</span></li>
                </ul>
                <p v-else class="rank-empty">Every measure is good on this period.</p>
            </section>
            <section class="sect" aria-label="How it is measured">
                <SectionTitle title="How it is measured" />
                <ul class="space-y-2 text-sm text-muted">
                    <li v-for="metric in METRICS" :key="metric.key">{{ metric.help }}.</li>
                    <li>A browser that cannot measure a value is left out of it, not counted as poor.</li>
                </ul>
            </section>
        </template>
    </ReportFrame>
</template>
