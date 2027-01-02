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
import ReportTable from "./ui/ReportTable.vue";
const campaignColumns = computed(() => [
    { id: "campaign", header: "Campaign" },
    { id: "spark", header: span.value, class: "max-[600px]:hidden" },
    { accessorKey: "views", header: "Views", num: true },
    ...(data.value.sessionsAvailable ? [{ accessorKey: "sessions", header: "Sessions", num: true, plain: true }] : []),
    ...(goal.value && data.value.sessionsAvailable ? [{ accessorKey: "goalConversions", header: goal.value.name, num: true, plain: true }] : []),
    { accessorKey: "change", header: "Change", num: true },
]);
</script>
<template>
    <ReportFrame title="Campaigns" :period="period" :today="today" :site-links="siteLinks" export-dimension="campaign" active-dimension="campaign">
        <template #main>
            <section class="sect is-last" aria-label="Campaigns">
                <SectionTitle title="Campaigns"><template #meta>{{ data.total }} tagged with UTM</template></SectionTitle>
                <ReportTable  v-if="rows.length" tall :rows="rows" :columns="campaignColumns">
                    <template #campaign-cell="{ row }">
                        <component :is="href(row.original) ? 'a' : 'span'" :href="href(row.original) ?? undefined" class="block text-sm leading-[1.45] hover:underline">{{ name(row.original) }}</component>
                        <small class="block text-[13px] text-(--dim)">{{ (row.original.sources ?? []).join(", ") }}</small>
                    </template>
                    <template #spark-cell="{ row }"><Sparkline v-if="row.original.series" :values="row.original.series" :max="peak" :width="130" :label="`${name(row.original)}, day by day`" /></template>
                    <template #views-cell="{ row }">{{ count(row.original.views) }}</template>
                    <template #sessions-cell="{ row }">{{ count(row.original.sessions) }}</template>
                    <template #goalConversions-cell="{ row }">{{ count(row.original.goalConversions) }}</template>
                    <template #change-cell="{ row }"><Delta :value="row.original.change ?? null" /></template>
                </ReportTable>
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
