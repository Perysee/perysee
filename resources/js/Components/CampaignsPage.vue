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
import RankList from "./ui/RankList.vue";
import Sparkline from "./ui/Sparkline.vue";
import Delta from "./ui/Delta.vue";
import WorthKnowing from "./ui/WorthKnowing.vue";
import WorthChart from "./ui/WorthChart.vue";
import { worthLegend } from "../charts/worth.mjs";
import { count } from "../format.mjs";
import { filterHref } from "../report-links.mjs";

// Campaigns: every campaign tagged with UTM, with its line, its views, its sessions, its goal and its change.
const props = defineProps(["website", "siteLinks", "period", "today", "campaigns", "days", "worth", "section"]);
const page = usePage();
const data = computed(() => props.campaigns ?? { rows: [], mediums: [], total: 0, sessionsAvailable: false, primaryGoal: null });
const rows = computed(() => data.value.rows ?? []);
const peak = computed(() => Math.max(1, ...rows.value.flatMap((row) => row.series ?? [])));
const goal = computed(() => data.value.primaryGoal);
const href = (row) => (row.values?.length ? filterHref(page.props.currentUrl ?? page.url, page.url, props.period, "campaign", row.values) : null);
const mediums = computed(() => (data.value.mediums ?? []).map((row) => ({ label: row.medium ?? "(none)", value: row.count, change: row.change })));
const worthAction = computed(() => (props.worth?.action ? { label: props.worth.action.label, href: props.worth.action.url } : null));
const span = computed(() => `${props.days?.length ?? 0} days`);
const name = (row) => row.label ?? row.campaign ?? "(no campaign name)";
</script>
<template>
    <ReportFrame title="Campaigns" :period="period" :today="today" :site-links="siteLinks" export-dimension="campaign" active-dimension="campaign">
        <template #main>
            <section class="sect is-last" aria-label="Campaigns">
                <SectionTitle title="Campaigns"><template #meta>{{ data.total }} tagged with UTM</template></SectionTitle>
                <table v-if="rows.length" class="dtable">
                    <thead>
                        <tr>
                            <th scope="col">Campaign</th>
                            <th scope="col" class="col-spark">{{ span }}</th>
                            <th scope="col" class="is-num">Views</th>
                            <th v-if="data.sessionsAvailable" scope="col" class="is-num">Sessions</th>
                            <th v-if="goal && data.sessionsAvailable" scope="col" class="is-num">{{ goal.name }}</th>
                            <th scope="col" class="is-num">Change</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.campaign ?? 'none'" class="is-tall">
                            <td>
                                <component :is="href(row) ? 'a' : 'span'" :href="href(row) ?? undefined" class="cell-title">{{ name(row) }}</component>
                                <small class="cell-sub">{{ (row.sources ?? []).join(", ") }}</small>
                            </td>
                            <td class="col-spark"><Sparkline v-if="row.series" :values="row.series" :max="peak" :width="130" :label="`${name(row)}, day by day`" /></td>
                            <td class="is-num">{{ count(row.views) }}</td>
                            <td v-if="data.sessionsAvailable" class="is-num is-plain">{{ count(row.sessions) }}</td>
                            <td v-if="goal && data.sessionsAvailable" class="is-num is-plain">{{ count(row.goalConversions) }}</td>
                            <td class="is-num"><Delta :value="row.change ?? null" /></td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="rank-empty">No campaign tagged with UTM in this period.</p>
            </section>
        </template>
        <template #side>
            <section v-if="worth" class="sect is-first">
                <WorthKnowing :title="worth.title" :body="worth.body" :action="worthAction" :legend="worthLegend(worth.chart)">
                    <WorthChart v-if="worth.chart" :chart="worth.chart" />
                </WorthKnowing>
            </section>
            <section v-if="mediums.length" class="sect" aria-label="By medium">
                <SectionTitle title="By medium" meta="views" />
                <RankList :rows="mediums" />
            </section>
        </template>
    </ReportFrame>
</template>
