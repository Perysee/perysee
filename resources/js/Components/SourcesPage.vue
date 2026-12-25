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
                <table v-if="rows.length" class="dtable">
                    <thead>
                        <tr>
                            <th scope="col">Source</th>
                            <th scope="col">Type</th>
                            <th v-if="rows[0]?.series" scope="col" class="col-spark">{{ span }}</th>
                            <th scope="col" class="is-num">Views</th>
                            <th v-if="bounces" scope="col" class="is-num">Bounce</th>
                            <th scope="col" class="is-num">Change</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.value">
                            <td><a :href="href(row)">{{ label(row) }}</a></td>
                            <td class="is-dim">{{ row.channelLabel }}</td>
                            <td v-if="rows[0]?.series" class="col-spark"><Sparkline v-if="row.series" :values="row.series" :max="peak" :width="150" :label="`${label(row)}, day by day`" /></td>
                            <td class="is-num">{{ count(row.count) }}</td>
                            <td v-if="bounces" class="is-num">{{ bounce.sources[row.value] === undefined ? "—" : `${bounce.sources[row.value]} %` }}</td>
                            <td class="is-num"><Delta :value="row.change ?? null" /></td>
                        </tr>
                    </tbody>
                </table>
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
