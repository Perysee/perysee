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
import { count, changeOf } from "../format.mjs";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import StatStrip from "./ui/StatStrip.vue";
import StepChart from "./ui/StepChart.vue";

// Sessions started day by day, the share that engaged, and the period before when it is compared.
const props = defineProps(["website", "siteLinks", "report", "period", "today", "series", "comparison"]);
const totals = computed(() => props.report.totals);
const strip = computed(() => [
    { key: "sessions", label: "Sessions started", value: totals.value.sessions === null ? "Unavailable" : count(totals.value.sessions), change: changeOf(totals.value.sessions, props.comparison?.totals?.sessions), active: true },
    { key: "engaged", label: "Engaged sessions", value: totals.value.engaged_sessions === null || totals.value.engaged_sessions === undefined ? "Unavailable" : count(totals.value.engaged_sessions), note: totals.value.sessions && totals.value.engaged_sessions != null ? `${Math.round((totals.value.engaged_sessions * 100) / totals.value.sessions)} % · 2+ pages, an event or a conversion` : "" },
    { key: "pageviews", label: "Pageviews", value: count(totals.value.pageviews), change: changeOf(totals.value.pageviews, props.comparison?.totals?.pageviews) },
]);
const dates = computed(() => props.series.map((point) => point.date ?? point.label));
const values = computed(() => props.series.map((point) => point.sessions));
const previous = computed(() => (props.comparison?.series?.length ? props.comparison.series.map((point) => point.sessions) : null));
</script>
<template>
    <ReportFrame single title="Sessions" :period="period" :today="today" :site-links="siteLinks">
        <template #main>
            <div v-if="totals.sessions === null" class="notice" role="status"><b>Session measurement required.</b> Sessions need sessions mode: in pageviews mode, visits have no identifier.</div>
            <StatStrip :items="strip" />
            <section v-if="totals.sessions !== null" class="sect is-last" aria-label="Sessions per day">
                <SectionTitle title="Sessions per day">
                    <template #actions><div v-if="previous" class="sc-legend"><div class="cl-item"><i class="cl-line" />This period</div><div class="cl-item"><i class="cl-line is-ghost" />Previous</div></div></template>
                </SectionTitle>
                <StepChart :dates="dates" :values="values" :previous="previous" unit="sessions" singular="session" label="Sessions per day" />
            </section>
        </template>
    </ReportFrame>
</template>
