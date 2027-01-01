<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, ref } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { confirmAction } from "../confirm.mjs";
import { queryUrl, reportFilters } from "../interface-query.mjs";
import { count } from "../format.mjs";
import { worthLegend } from "../charts/worth.mjs";
import { useReportJob } from "../report-job.mjs";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import StatStrip from "./ui/StatStrip.vue";
import FunnelChart from "./ui/FunnelChart.vue";
import RateSteps from "./ui/RateSteps.vue";
import DotPlot from "./ui/DotPlot.vue";
import WorthKnowing from "./ui/WorthKnowing.vue";
import WorthSplit from "./ui/WorthSplit.vue";
import FunnelEditor from "./FunnelEditor.vue";
import EmptyState from "./EmptyState.vue";

const props = defineProps(["website", "siteLinks", "canUpdate", "can", "period", "today", "funnel", "steps", "version", "versions", "job", "worth", "reportLinks", "updateUrl", "archiveUrl", "calculateUrl"]);
const page = usePage();
const { status, pollError } = useReportJob(props);
const editing = ref(false);
const data = computed(() => status.value?.data);
const running = computed(() => status.value && !["ready", "error"].includes(status.value.status));
const detail = computed(() => props.steps.map((step) => step.label || step.value).join(" → "));
const lastLabel = computed(() => data.value?.steps?.at(-1)?.label ?? "Completed");
const strip = computed(() => [
    { key: "rate", label: "Conversion", value: data.value.conversion_rate === null || data.value.conversion_rate === undefined ? "—" : `${String(data.value.conversion_rate).replace(/\.?0+$/, "")} %`, active: true },
    { key: "entered", label: "Entered", value: count(data.value.entries) },
    { key: "done", label: lastLabel.value, value: count(data.value.conversions) },
]);
const average = computed(() => data.value?.daily?.average ?? data.value?.conversion_rate ?? null);
const averageText = computed(() => (average.value === null ? "" : `${Math.round(average.value)} %`));
const worthAction = computed(() => (props.worth?.action ? { label: props.worth.action.label, href: props.worth.action.url } : null));
const navigate = (extras) => router.get(queryUrl(page.props.currentUrl, { ...reportFilters(page.url), from: props.period.from, to: props.period.to, version: props.version, ...extras }));
const archive = async () => {
    if (await confirmAction({ title: "Archive this funnel?", description: "Its definitions remain available.", confirmLabel: "Archive" })) router.delete(props.archiveUrl);
};
const refresh = () => router.post(props.calculateUrl, { ...reportFilters(page.url), from: props.period.from, to: props.period.to, version: props.version }, { preserveScroll: true });
</script>
<template>
    <ReportFrame title="Funnels" :period="period" :today="today" :site-links="siteLinks" :detail="detail" :exportable="false">
        <template #main>
            <div v-if="website.tracking_mode !== 'sessions'" class="notice" role="status">
                <b>Session measurement required.</b> Actions cannot be connected in identifier-free pageview mode. Session measurement remains subject to your consent configuration.
                <a v-if="canUpdate" :href="siteLinks.edit">Site settings</a>
            </div>
            <div v-if="pollError" class="notice" role="status">{{ pollError === "final" ? "The calculation continues on the scheduler. Reload the page to check it again." : "Status unavailable, retrying automatically." }}</div>
            <div v-if="running" class="notice" role="status"><b>Calculating session flows.</b> {{ status.scanned_events }} events scanned · {{ status.status }}. The scheduler processes small resumable batches. Check Health if this does not advance.</div>
            <div v-if="status?.status === 'error'" class="notice is-error" role="alert"><b>Calculation failed.</b> {{ status.error }}</div>
            <section v-if="editing" class="sect is-first"><FunnelEditor :initial="funnel" :steps="steps" :url="updateUrl" :editing="true" @saved="editing = false" /></section>
            <template v-if="data">
                <div v-for="note in data.coverage?.notes ?? (data.coverage?.status !== 'available' ? [data.coverage.message] : [])" :key="note" class="notice" role="status">{{ note }}</div>
                <StatStrip :items="strip" />
                <section v-if="data.entries" class="sect">
                    <SectionTitle :title="funnel.name" meta="sessions · hatched = lost at this step" />
                    <FunnelChart :steps="data.steps" />
                </section>
                <EmptyState v-else title="No complete session data for this selection" description="Check the steps, the filters, session mode and retained history." icon="i-tabler-filter" :actions="[]" />
                <section v-if="data.daily?.series?.length" class="sect">
                    <SectionTitle title="Conversion rate per day" meta="line = average" />
                    <RateSteps :series="data.daily.series" :average="average" />
                </section>
                <p class="updated">Updated {{ status.updated_at }} UTC · version {{ version }}</p>
            </template>
        </template>
        <template #side>
            <section v-if="worth" class="sect is-first">
                <WorthKnowing :title="worth.title" :body="worth.body" :action="worthAction" :legend="worthLegend(worth.chart)"><WorthSplit :chart="worth.chart" /></WorthKnowing>
            </section>
            <section v-if="data?.by_channel?.length" class="sect" :class="{ 'is-first': !worth }">
                <SectionTitle title="By source" :meta="`line = ${averageText} average`" />
                <DotPlot :rows="data.by_channel" :average="average ?? 0" />
            </section>
            <section v-if="data?.by_device?.length" class="sect">
                <SectionTitle title="By device" :meta="`line = ${averageText} average`" />
                <DotPlot :rows="data.by_device" :average="average ?? 0" />
            </section>
            <section class="sect" :class="{ 'is-first': !worth && !data?.by_channel?.length }" aria-label="This funnel">
                <SectionTitle title="This funnel" />
                <label v-if="versions.length > 1" class="fn-version">Version
                    <USelect :model-value="version" size="sm" aria-label="Version" :items="versions.map((value) => ({ value: value, label: `Version ${value}` }))" @update:model-value="navigate({ version: $event })" />
                </label>
                <div class="fn-actions">
                    <UButton color="neutral" variant="outline" size="sm" external :to="queryUrl(siteLinks.funnels, { from: period.from, to: period.to })">All funnels</UButton>
                    <UButton color="neutral" variant="outline" size="sm" v-if="job" @click="refresh">Refresh report</UButton>
                    <template v-if="canUpdate">
                        <UButton color="neutral" variant="outline" size="sm" @click="editing = !editing">Edit</UButton>
                        <UButton color="neutral" variant="outline" size="sm" @click="archive">Archive</UButton>
                    </template>
                </div>
            </section>
        </template>
    </ReportFrame>
</template>
