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
import TrendSection from "./TrendSection.vue";
import { changeOf, count } from "../format.mjs";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "exportUrl"]);
const duration = (seconds) => (seconds < 60 ? `${seconds} s` : `${Math.floor(seconds / 60)} min ${String(seconds % 60).padStart(2, "0")} s`);
const name = (path) => (path === "(other)" ? "Other pages" : path);
const points = (key) => (props.report.previous_figures.views ? `${props.report.all[key] >= props.report.previous_figures[key] ? "+" : ""}${props.report.all[key] - props.report.previous_figures[key]} points on the period before` : "");
const strip = computed(() => [
    { key: "views", label: "Page views read", value: count(props.report.total), change: changeOf(props.report.total, props.report.previous), active: true },
    { key: "time", label: "Time on screen", value: duration(props.report.all.seconds), note: props.report.previous_figures.views ? `${duration(props.report.previous_figures.seconds)} the period before` : "" },
    { key: "half", label: "Reach half", value: `${props.report.all.depth50} %`, note: points("depth50") },
    { key: "end", label: "Reach the end", value: `${props.report.all.depth100} %`, note: points("depth100") },
]);
const depths = computed(() => [25, 50, 75, 100].map((level) => ({ label: level === 100 ? "The end" : `${level} % of the page`, value: props.report.all[`depth${level}`] })));
const longest = computed(() => [...props.report.rows].sort((a, b) => b.seconds - a.seconds).slice(0, 5).map((row) => ({ label: name(row.path), value: row.seconds })));
</script>
<template>
    <ReportFrame title="Reading" :period="period" :today="today" :site-links="siteLinks" :filter="false" :exportable="false" :export-href="report.rows.length ? exportUrl : null" :single="!report.rows.length">
        <template #main>
            <section v-if="!report.rows.length" class="sect is-last">
                <EmptyState title="Nothing read in this period" :description="website.track_reading ? 'A page view is counted when the visitor leaves the page or puts it away.' : 'Turn on “Reading” in the settings of this site to measure it.'" icon="i-tabler-book" />
                <div v-if="!website.track_reading && siteLinks.edit" class="mt-4 flex justify-center">
                    <UButton :to="siteLinks.edit" label="Site settings" color="neutral" variant="outline" size="sm" />
                </div>
            </section>
            <template v-else>
                <StatStrip :items="strip" />
                <TrendSection title="Page views read per day" :series="report.series" :previous="report.before_series" unit="views" singular="view" />
                <section class="sect is-last" aria-label="Pages">
                    <SectionTitle title="Pages" :meta="`${report.rows.length} ${report.rows.length === 1 ? 'page' : 'pages'}`" />
                    <table class="dtable">
                        <thead><tr><th scope="col">Page</th><th scope="col" class="is-num">Views</th><th scope="col" class="is-num">Time</th><th scope="col" class="is-num max-sm:hidden">Half</th><th scope="col" class="is-num">End</th></tr></thead>
                        <tbody>
                            <tr v-for="row in report.rows" :key="row.path">
                                <td class="break-all">{{ name(row.path) }}</td>
                                <td class="is-num"><b>{{ count(row.views) }}</b></td>
                                <td class="is-num whitespace-nowrap">{{ duration(row.seconds) }}</td>
                                <td class="is-num max-sm:hidden">{{ row.depth50 }} %</td>
                                <td class="is-num">{{ row.depth100 }} %</td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </template>
        </template>
        <template #side>
            <section class="sect is-first" aria-label="How far they read">
                <SectionTitle title="How far they read" meta="share of views" />
                <RankList :rows="depths" :format="(row) => `${row.value} %`" />
            </section>
            <section class="sect" aria-label="Longest on screen">
                <SectionTitle title="Longest on screen" />
                <RankList :rows="longest" :format="(row) => duration(row.value)" />
            </section>
        </template>
    </ReportFrame>
</template>
