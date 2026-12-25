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
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import HeadlineChart from "./ui/HeadlineChart.vue";
import GapBars from "./ui/GapBars.vue";
import StepArea from "./ui/StepArea.vue";
import RankList from "./ui/RankList.vue";
import WorthKnowing from "./ui/WorthKnowing.vue";
import WorthChart from "./ui/WorthChart.vue";
import { worthLegend } from "../charts/worth.mjs";
import { queryUrl } from "../interface-query.mjs";

// Traffic: the headline chart, the gap with the same day before, the shape of a week and of a day.
const props = defineProps(["website", "siteLinks", "period", "today", "report", "series", "comparison", "pagesPerSession", "gap", "weekdays", "hours", "topPages", "topSources", "worth", "section", "bounce", "visitors", "proxyWarning"]);
const to = (url) => queryUrl(url, { from: props.period.from, to: props.period.to, compare: props.period.compare === "previous" ? "previous" : null });
const worthAction = computed(() => (props.worth?.action ? { label: props.worth.action.label, href: props.worth.action.url } : null));
const pages = computed(() => (props.topPages ?? []).map((row) => ({ label: row.value, value: row.count, change: row.change })));
const sources = computed(() => (props.topSources ?? []).map((row) => ({ label: row.category === "direct" ? "Direct" : (row.label ?? row.value), value: row.count, change: row.change })));
const hourLabels = Array.from({ length: 24 }, (_, hour) => `${hour}h`);
const hoursShown = computed(() => (props.hours?.available ? props.hours.values : null));
const weekLabels = computed(() => (props.weekdays ?? []).map((day) => day.label));
const gapMeta = computed(() => (props.gap ? `${props.gap.ahead >= props.gap.behind ? "ahead" : "behind"} on ${props.gap.ahead >= props.gap.behind ? props.gap.ahead : props.gap.behind} of ${props.gap.total} days` : ""));
</script>
<template>
    <ReportFrame title="Traffic" :period="period" :today="today" :site-links="siteLinks">
        <template #main>
            <HeadlineChart :visitors="visitors" :bounce="bounce" :website="website" :site-links="siteLinks" :period="period" :report="report" :series="series" :comparison="comparison" :pages-per-session="pagesPerSession" />
            <section v-if="gap && gap.days.length" class="sect" aria-label="Gap with the same day before">
                <SectionTitle title="Gap with the same day before" :meta="gapMeta" />
                <GapBars :days="gap.days" />
            </section>
            <div v-if="weekdays || hours" class="split">
                <section v-if="weekdays" class="sect is-last" aria-label="By weekday">
                    <SectionTitle title="By weekday" />
                    <StepArea title="By weekday" :values="weekdays.map((day) => day.count)" :labels="weekLabels" />
                </section>
                <section v-if="hours" class="sect is-last" aria-label="By hour">
                    <SectionTitle title="By hour" />
                    <StepArea v-if="hoursShown" title="By hour" :values="hoursShown" :labels="hourLabels" :every="4" />
                    <p v-else class="rank-empty">The hours are not kept long enough for this period.</p>
                </section>
            </div>
        </template>
        <template #side>
            <section v-if="worth" class="sect is-first">
                <WorthKnowing :title="worth.title" :body="worth.body" :action="worthAction" :legend="worthLegend(worth.chart)">
                    <WorthChart v-if="worth.chart" :chart="worth.chart" />
                </WorthKnowing>
            </section>
            <section class="sect" aria-label="Pages">
                <SectionTitle title="Pages" meta="views" />
                <RankList :rows="pages" />
            </section>
            <section class="sect" aria-label="Sources">
                <SectionTitle title="Sources" meta="views" />
                <RankList :rows="sources" />
            </section>
        </template>
    </ReportFrame>
</template>
