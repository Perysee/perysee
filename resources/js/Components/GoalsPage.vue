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
import { usePage } from "@inertiajs/vue3";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import Delta from "./ui/Delta.vue";
import WorthKnowing from "./ui/WorthKnowing.vue";
import WorthChart from "./ui/WorthChart.vue";
import GoalEditor from "./GoalEditor.vue";
import TargetBar from "./TargetBar.vue";
import EmptyState from "./EmptyState.vue";
import { worthLegend } from "../charts/worth.mjs";
import { count, ratio } from "../format.mjs";
import { stepArea, stepPath } from "../charts/steps.mjs";
import { queryUrl, reportFilters } from "../interface-query.mjs";

// Goals: every active goal with its staircase on one scale, its sessions and its rate; a new goal is made at the side.
const props = defineProps(["website", "goals", "limit", "can", "createUrl", "previewUrl", "siteLinks", "period", "today", "worth"]);
const page = usePage();
const creating = ref(false);
// The goal that converts most comes first.
const active = computed(() => props.goals.filter((goal) => !goal.archived_at).sort((a, b) => (b.conversions ?? b.hits ?? 0) - (a.conversions ?? a.hits ?? 0)));
const archived = computed(() => props.goals.filter((goal) => goal.archived_at));
const sessions = computed(() => props.website.tracking_mode === "sessions");
const W = 640;
const H = 72;
const valuesOf = (goal) => (goal.series ?? []).map((point) => (sessions.value ? point.conversions : point.hits) ?? 0);
const peak = computed(() => Math.max(1, ...active.value.flatMap(valuesOf)));
const rows = computed(() =>
    active.value.map((goal) => {
        const values = valuesOf(goal);
        const box = { x: 0, y: 4, width: W, height: H - 4, max: peak.value };
        return { goal, values, area: values.length ? stepArea(values, box) : "", line: values.length ? stepPath(values, box) : "" };
    }),
);
const href = (goal) => queryUrl(goal.url, { ...reportFilters(page.url), from: props.period.from, to: props.period.to, compare: props.period.compare === "previous" ? "previous" : null });
const kind = (goal) => `${goal.type === "event" ? "event" : "page"} · ${goal.value}${goal.threshold > 1 ? ` · on hit ${goal.threshold}` : ""}`;
const worthAction = computed(() => (props.worth?.action ? { label: props.worth.action.label, href: props.worth.action.url } : null));
const canCreate = computed(() => props.can?.manageMeasurement);
const full = computed(() => active.value.length >= props.limit);
const rateChange = (goal) => (goal.rate !== null && goal.previousRate ? Math.round(((goal.rate - goal.previousRate) / goal.previousRate) * 100) : (goal.change ?? null));
</script>
<template>
    <ReportFrame title="Goals" :period="period" :today="today" :site-links="siteLinks" :exportable="false">
        <template #main>
            <section class="sect is-last" aria-label="Your goals">
                <SectionTitle title="Your goals" :meta="sessions ? 'converted sessions · same scale' : 'hits · same scale'" />
                <p v-if="!sessions" class="rank-empty goal-note"><b>Session measurement required.</b> Without sessions only the hits on a goal are counted; conversions and the conversion rate need session measurement.</p>
                <ul v-if="rows.length" class="goal-rows">
                    <li v-for="row in rows" :key="row.goal.id">
                        <a class="goal-row" :href="href(row.goal)">
                            <span class="gr-name"><b>{{ row.goal.name }}</b><small>{{ kind(row.goal) }}</small></span>
                            <svg v-if="row.line" :viewBox="`0 0 ${W} ${H}`" preserveAspectRatio="none" role="img" :aria-label="`${row.goal.name}, day by day`">
                                <path :d="row.area" class="cb-area" />
                                <path :d="row.line" class="cb-line" vector-effect="non-scaling-stroke" />
                            </svg>
                            <span v-else class="gr-empty" />
                            <span class="gr-figure"><b>{{ count(sessions ? row.goal.conversions : row.goal.hits) }}</b><small>{{ sessions ? "sessions" : "hits" }}</small></span>
                            <span v-if="sessions" class="gr-figure"><b>{{ row.goal.rate === null || row.goal.rate === undefined ? "—" : `${ratio(row.goal.rate, 1)} %` }}</b><Delta :value="rateChange(row.goal)" /></span>
                        </a>
                        <TargetBar v-if="row.goal.target" :target="row.goal.target" class="pb-4" />
                    </li>
                </ul>
                <EmptyState v-else title="Your first goal" description="Pick a thank-you page or a signup event to see how many sessions reach it and where they come from." icon="i-tabler-target" :actions="canCreate ? [{ label: 'Create goal', icon: 'i-tabler-plus', onClick: () => (creating = true) }] : []" />
                <template v-if="archived.length">
                    <SectionTitle class="gr-archived" title="Archived" :meta="`${archived.length}`" />
                    <ul class="goal-rows is-dim">
                        <li v-for="goal in archived" :key="goal.id"><a class="goal-row is-archived" :href="href(goal)"><span class="gr-name"><b>{{ goal.name }}</b><small>{{ kind(goal) }}</small></span></a></li>
                    </ul>
                </template>
            </section>
        </template>
        <template #side>
            <section v-if="worth" class="sect is-first">
                <WorthKnowing :title="worth.title" :body="worth.body" :action="worthAction" :legend="worthLegend(worth.chart)">
                    <WorthChart v-if="worth.chart" :chart="worth.chart" />
                </WorthKnowing>
            </section>
            <section v-if="canCreate" class="sect" aria-label="New goal">
                <SectionTitle title="New goal" />
                <template v-if="!creating">
                    <p class="side-text">A thank-you page or an event. Sessions that reach it are counted.</p>
                    <button type="button" class="btn-solid" :disabled="full" @click="creating = true">Create goal</button>
                    <p class="side-note">{{ active.length }} of {{ limit }} active goals</p>
                </template>
                <GoalEditor v-else :url="createUrl" :preview-url="previewUrl" @saved="creating = false" />
            </section>
        </template>
    </ReportFrame>
</template>
