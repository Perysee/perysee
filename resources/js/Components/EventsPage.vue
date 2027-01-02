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
import { usePage } from "@inertiajs/vue3";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import StatStrip from "./ui/StatStrip.vue";
import StackedSteps from "./ui/StackedSteps.vue";
import Sparkline from "./ui/Sparkline.vue";
import Delta from "./ui/Delta.vue";
import { count, ratio } from "../format.mjs";
import { filterHref } from "../report-links.mjs";
import { queryUrl } from "../interface-query.mjs";

// Events: the figures, the days stacked by name, then every event with its line, its count and its change.
const props = defineProps(["website", "siteLinks", "period", "today", "report", "events", "dimensionReport", "days", "section", "comparison"]);
const page = usePage();
const rows = computed(() => props.dimensionReport?.data ?? []);
const peak = computed(() => Math.max(1, ...rows.value.flatMap((row) => row.series ?? [])));
const stack = computed(() => props.events?.stack ?? { series: [], legend: [] });
const perSession = computed(() => props.events?.perSession ?? null);
const change = computed(() => props.comparison?.totals?.custom_events ? Math.round(((props.report.totals.custom_events - props.comparison.totals.custom_events) / props.comparison.totals.custom_events) * 100) : null);
const strip = computed(() => [
    { key: "events", label: "Events", value: count(props.report.totals.custom_events), change: change.value, active: true },
    { key: "names", label: "Event names", value: count(props.events?.names ?? 0) },
    { key: "per", label: "Events / session", value: ratio(perSession.value?.value ?? null), change: perSession.value?.change ?? null },
]);
const href = (row) => filterHref(page.props.currentUrl ?? page.url, page.url, props.period, "event", row.value);
const propertiesHref = computed(() => queryUrl(`${props.siteLinks.events}/properties`, { from: props.period.from, to: props.period.to }));
const span = computed(() => `${props.days?.length ?? 0} days`);
import ReportTable from "./ui/ReportTable.vue";
const eventColumns = computed(() => [
    { accessorKey: "value", header: "Event", td: "font-mono text-sm leading-[1.45]" },
    ...(rows.value[0]?.series ? [{ id: "spark", header: span.value, class: "max-[600px]:hidden" }] : []),
    { accessorKey: "count", header: "Count", num: true },
    { accessorKey: "change", header: "Change", num: true },
]);
</script>
<template>
    <ReportFrame title="Events" :period="period" :today="today" :site-links="siteLinks" export-dimension="event" active-dimension="event">
        <template #main>
            <StatStrip :items="strip" />
            <section class="sect" aria-label="Events per day">
                <SectionTitle title="Events per day" />
                <StackedSteps v-if="stack.series.length" :series="stack.series" :legend="stack.legend" label="Events per day, stacked by name" />
                <p v-else class="rank-empty">No event in this period.</p>
            </section>
            <section class="sect is-last" aria-label="All events">
                <SectionTitle title="All events" meta="click to see properties" />
                <ReportTable  v-if="rows.length" :rows="rows" :columns="eventColumns">
                    <template #value-cell="{ row }"><a :href="href(row.original)" class="text-sm leading-[1.45] hover:underline">{{ row.original.value }}</a></template>
                    <template #spark-cell="{ row }"><Sparkline v-if="row.original.series" :values="row.original.series" :max="peak" :width="150" :label="`${row.original.value}, day by day`" /></template>
                    <template #count-cell="{ row }">{{ count(row.original.count) }}</template>
                    <template #change-cell="{ row }"><Delta :value="row.original.change ?? null" /></template>
                </ReportTable>
                <p v-else class="rank-empty">No event in this period.</p>
            </section>
        </template>
        <template #side>
            <section class="sect" aria-label="Properties">
                <SectionTitle title="Properties" />
                <p class="side-lead">Attributes of an event</p>
                <p class="side-text">Send up to five short attributes with an event. They are counted per day, never per visitor.</p>
                <pre class="snippet" aria-label="Example">lueur.track('purchase', {
  props: { payment: 'card' }
})</pre>
                <UButton color="neutral" variant="outline" size="sm" external :to="propertiesHref">See the properties</UButton>
            </section>
            <section v-if="siteLinks.goals" class="sect" aria-label="Make it a goal">
                <SectionTitle title="Make it a goal" />
                <p class="side-text">Turn any event into a conversion rate.</p>
                <UButton color="neutral" variant="outline" size="sm" external :to="siteLinks.goals">Create goal</UButton>
            </section>
        </template>
    </ReportFrame>
</template>
