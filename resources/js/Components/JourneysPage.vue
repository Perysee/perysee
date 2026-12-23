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
import { queryUrl, reportFilters } from "../interface-query.mjs";
import { count } from "../format.mjs";
import { worthLegend } from "../charts/worth.mjs";
import { flowLabel, flowLayout } from "../charts/flow.mjs";
import { useReportJob } from "../report-job.mjs";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import RankList from "./ui/RankList.vue";
import WorthKnowing from "./ui/WorthKnowing.vue";
import WorthSplit from "./ui/WorthSplit.vue";
import EmptyState from "./EmptyState.vue";

const props = defineProps(["website", "siteLinks", "canUpdate", "can", "period", "today", "start", "job", "worth", "reportLinks", "calculateUrl"]);
const page = usePage();
const { status, pollError } = useReportJob(props);
const startType = ref(props.start?.type || "path");
const startValue = ref(props.start?.value || "/");
const data = computed(() => status.value?.data);
const running = computed(() => status.value && !["ready", "error"].includes(status.value.status));
const W = 900;
const layout = computed(() => (data.value?.entries ? flowLayout(data.value, { width: W, height: 520 }) : null));
const columnLabels = computed(() => (layout.value ? Array.from({ length: layout.value.columns }, (_, index) => `Step ${index + 1}`) : []));
const tone = (node) => (node.kind !== "step" ? (node.kind === "pending" ? "pending" : "left") : /^Event:/.test(node.label) ? "event" : "step");
const paths = computed(() =>
    (data.value?.paths ?? []).map((path) => ({ key: path.labels.join(">"), label: path.labels.map((label) => label.replace(/^Event:\s*/, "")).join(" → "), value: path.count })),
);
const worthAction = computed(() => (props.worth?.action ? { label: props.worth.action.label, href: props.worth.action.url } : null));
const explore = () => router.get(queryUrl(page.props.currentUrl, { ...reportFilters(page.url), from: props.period.from, to: props.period.to, start_type: startType.value, start_value: startValue.value }));
</script>
<template>
    <ReportFrame title="Journeys" :period="period" :today="today" :site-links="siteLinks" :exportable="false">
        <template #main>
            <section class="sect is-first">
                <SectionTitle title="Starting point" />
                <form class="jy-start" @submit.prevent="explore">
                    <select v-model="startType" aria-label="Starting action"><option value="path">Page</option><option value="event">Event</option></select>
                    <input v-model="startValue" required maxlength="512" aria-label="Exact value" :placeholder="startType === 'path' ? '/' : 'event_name'" />
                    <button type="submit" class="btn-solid">Explore</button>
                </form>
            </section>
            <div v-if="website.tracking_mode !== 'sessions'" class="notice" role="status">
                <b>Session measurement required.</b> Actions cannot be connected in identifier-free pageview mode. Session measurement remains subject to your consent configuration.
                <a v-if="canUpdate" :href="siteLinks.edit">Site settings</a>
            </div>
            <div v-if="pollError" class="notice" role="status">{{ pollError === "final" ? "The calculation continues on the scheduler. Reload the page to check it again." : "Status unavailable, retrying automatically." }}</div>
            <div v-if="running" class="notice" role="status"><b>Calculating session flows.</b> {{ status.scanned_events }} events scanned · {{ status.status }}. The scheduler processes small resumable batches. Check Health if this does not advance.</div>
            <div v-if="status?.status === 'error'" class="notice is-error" role="alert"><b>Calculation failed.</b> {{ status.error }}</div>
            <template v-if="data">
                <div v-for="note in data.coverage?.notes ?? (data.coverage?.status !== 'available' ? [data.coverage.message] : [])" :key="note" class="notice" role="status">{{ note }}</div>
                <section v-if="layout" class="sect">
                    <SectionTitle title="Session flow" meta="blue continues · grey leaves" />
                    <div class="flow-scroll" tabindex="0">
                        <div class="flow" :style="{ height: `${layout.height + 40}px` }" role="img" :aria-label="`Session flow from ${start?.value ?? '/'}: ${layout.nodes.map((node) => `${flowLabel(node)} ${node.value}`).join(', ')}`">
                            <span v-for="(label, index) in columnLabels" :key="label" class="flow-col" :style="{ left: `${(index / layout.columns) * 100}%` }">{{ label }}</span>
                            <svg :viewBox="`0 0 ${W} ${layout.height}`" preserveAspectRatio="none" aria-hidden="true" :style="{ height: `${layout.height}px` }">
                                <path v-for="(ribbon, index) in layout.ribbons" :key="index" :d="ribbon.path" :class="ribbon.leaves ? 'flow-out' : 'flow-on'" />
                            </svg>
                            <div v-for="node in layout.nodes" :key="node.name" class="flow-node" :class="`is-${tone(node)}`" :style="{ left: `${(node.x / W) * 100}%`, top: `${node.y + 40}px`, height: `${node.h}px` }">
                                <i />
                                <span><b>{{ flowLabel(node) }}</b><small>{{ count(node.value) }} · {{ node.share }}%</small></span>
                            </div>
                        </div>
                    </div>
                </section>
                <EmptyState v-else title="No complete session data for this selection" description="Check the starting point, filters, session mode and retained history." icon="i-tabler-route" :actions="[]" />
                <p class="updated">Updated {{ status.updated_at }} UTC</p>
            </template>
        </template>
        <template #side>
            <section v-if="worth" class="sect is-first">
                <WorthKnowing :title="worth.title" :body="worth.body" :action="worthAction" :legend="worthLegend(worth.chart)"><WorthSplit :chart="worth.chart" /></WorthKnowing>
            </section>
            <section v-if="paths.length" class="sect" :class="{ 'is-first': !worth }">
                <SectionTitle title="Most common paths" meta="sessions" />
                <RankList :rows="paths" />
            </section>
        </template>
    </ReportFrame>
</template>
