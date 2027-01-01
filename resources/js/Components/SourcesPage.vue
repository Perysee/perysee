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
import ChannelRows from "./ui/ChannelRows.vue";
import RankList from "./ui/RankList.vue";
import Sparkline from "./ui/Sparkline.vue";
import Delta from "./ui/Delta.vue";
import WorthKnowing from "./ui/WorthKnowing.vue";
import WorthChart from "./ui/WorthChart.vue";
import { worthLegend } from "../charts/worth.mjs";
import { count } from "../format.mjs";
import { filterHref } from "../report-links.mjs";

// Sources: the six channels on one scale, then every source with its line, its views and its change.
const props = defineProps(["website", "siteLinks", "period", "today", "channels", "whatGrew", "dimensionReport", "days", "worth", "section", "bounce"]);
const page = usePage();
const rows = computed(() => props.dimensionReport?.data ?? []);
const peak = computed(() => Math.max(1, ...rows.value.flatMap((row) => row.series ?? [])));
const href = (row) => filterHref(page.props.currentUrl ?? page.url, page.url, props.period, "source", row.value);
const label = (row) => (row.category === "direct" ? "Direct" : (row.label ?? row.value));
const grew = computed(() => (props.whatGrew ?? []).map((row) => ({ label: row.value === "Direct" ? "Direct" : (row.label ?? row.value), value: row.gain, format: (item) => count(item.value) })));
const worthAction = computed(() => (props.worth?.action ? { label: props.worth.action.label, href: props.worth.action.url } : null));
const bounces = computed(() => Object.keys(props.bounce?.sources ?? {}).length > 0);
const span = computed(() => `${props.days?.length ?? 0} days`);
const columns = computed(() => [
    { accessorKey: "value", header: "Source" },
    { accessorKey: "channelLabel", header: "Type", meta: { class: { td: "text-muted" } } },
    ...(rows.value[0]?.series ? [{ accessorKey: "series", header: span.value, meta: { class: { th: "max-[600px]:hidden", td: "max-[600px]:hidden" } } }] : []),
    { accessorKey: "count", header: "Views", cell: ({ row }) => count(row.original.count), meta: { class: { th: 'text-end', td: 'text-end tabular-nums' } } },
    ...(bounces.value ? [{ id: "bounce", header: "Bounce", cell: ({ row }) => (props.bounce.sources[row.original.value] === undefined ? "n/a" : `${props.bounce.sources[row.original.value]} %`), meta: { class: { th: 'text-end', td: 'text-end tabular-nums' } } }] : []),
    { accessorKey: "change", header: "Change", meta: { class: { th: 'text-end', td: 'text-end tabular-nums' } } },
]);
</script>
<template>
    <ReportFrame title="Sources" :period="period" :today="today" :site-links="siteLinks" export-dimension="source" active-dimension="source">
        <template #main>
            <section class="sect" aria-label="Channels">
                <SectionTitle title="Channels" meta="same scale" />
                <ChannelRows :channels="channels" />
            </section>
            <section class="sect is-last" aria-label="All sources">
                <SectionTitle title="All sources"><template #meta>{{ rows.length }} {{ rows.length === 1 ? "source" : "sources" }}</template></SectionTitle>
                <UTable v-if="rows.length" :data="rows" :columns="columns" :ui="{ th: 'px-0 pe-4 py-2.5 text-[13px] font-normal text-muted', td: 'px-0 pe-4 py-2.5 text-sm text-default whitespace-normal', separator: 'bg-(--ui-border-muted)', tbody: 'divide-(--ui-border-muted)' }">
                    <template #value-cell="{ row }"><ULink :href="href(row.original)" class="hover:underline">{{ label(row.original) }}</ULink></template>
                    <template #series-cell="{ row }"><Sparkline v-if="row.original.series" :values="row.original.series" :max="peak" :width="150" :label="`${label(row.original)}, day by day`" /></template>
                    <template #change-cell="{ row }"><Delta :value="row.original.change ?? null" /></template>
                </UTable>
                <p v-else class="rank-empty">No source measured in this period.</p>
            </section>
        </template>
        <template #side>
            <section v-if="worth" class="sect is-first">
                <WorthKnowing :title="worth.title" :body="worth.body" :action="worthAction" :legend="worthLegend(worth.chart)">
                    <WorthChart v-if="worth.chart" :chart="worth.chart" />
                </WorthKnowing>
            </section>
            <section v-if="grew.length" class="sect" aria-label="What grew">
                <SectionTitle title="What grew" meta="extra views" />
                <RankList :rows="grew" />
            </section>
        </template>
    </ReportFrame>
</template>
