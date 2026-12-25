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
import StatStrip from "./StatStrip.vue";
import SectionTitle from "./SectionTitle.vue";
import StepChart from "./StepChart.vue";
import SiteState from "../Home/SiteState.vue";
import { isWaiting, siteMetrics } from "../../home/metrics.mjs";
import { changeOf, count, ratio } from "../../format.mjs";

// What opens every report of the traffic: the four figures of the period, and under them the one the reader picked,
// drawn day by day against the period before.
const props = defineProps({
    website: { type: Object, required: true },
    siteLinks: { type: Object, required: true },
    period: { type: Object, required: true },
    report: { type: Object, required: true },
    series: { type: Array, required: true },
    comparison: { type: Object, default: null },
    pagesPerSession: { type: Object, default: null },
    initial: { type: String, default: "pageviews" },
    // A filtered report: all the views of the period without the filter, and what the filter is about.
    allViews: { type: Number, default: null },
    subject: { type: String, default: "" },
    // The bounce rate of the period (sessions mode), from the sessions that ended.
    bounce: { type: Object, default: null },
    // Visitors per day, for a site that counts them.
    visitors: { type: Object, default: null },
});
const metric = ref(props.initial);
const names = { pageviews: "Pageviews", sessions: "Sessions", custom_events: "Events", bounce: "Bounce rate", visitors: "Visitors" };
const units = { pageviews: ["views", "view"], sessions: ["sessions", "session"], custom_events: ["events", "event"], bounce: ["%", "%"], visitors: ["visitors", "visitor"] };
const waiting = computed(() => isWaiting(props.website));
const site = computed(() => ({ ...props.website, tracking_url: props.siteLinks.tracking, verify_url: props.siteLinks.verify }));
const metrics = computed(() => Object.fromEntries(siteMetrics(props.report, props.comparison ?? null).map((item) => [item.key, item])));
const delta = (key) => (metrics.value[key]?.variation?.percent ? changeOf(props.report.totals[key], props.comparison?.totals?.[key]) : null);
const note = (key) => (metrics.value[key]?.unavailable ? "Unavailable on this site" : metrics.value[key]?.variation?.percent ? "" : (metrics.value[key]?.variation?.reasonText ?? ""));
const share = computed(() => (props.allViews ? { key: "share", label: "Share of all views", value: `${Math.round((props.report.totals.pageviews / props.allViews) * 100)}\u00a0%` } : null));
const bounceNote = computed(() => {
    const { rate, previous } = props.bounce ?? {};
    if (rate === null || rate === undefined) return props.website.tracking_mode === "sessions" ? "No session has ended yet" : "Needs sessions mode";
    if (previous === null || previous === undefined) return "Of ended sessions";

    return `${rate > previous ? "+" : ""}${rate - previous} points on the period before`;
});
const bounceCell = computed(() => (props.bounce ? { key: "bounce", label: "Bounce rate", value: props.bounce.rate === null ? "Unavailable" : `${props.bounce.rate} %`, note: bounceNote.value } : null));
const visitorCell = computed(() => (props.visitors ? { key: "visitors", label: "Visitors", value: count(props.visitors.total), change: changeOf(props.visitors.total, props.visitors.previous), note: "Counted once a day" } : null));
const strip = computed(() =>
    [
        { key: "pageviews", label: "Pageviews", value: count(props.report.totals.pageviews), change: delta("pageviews"), note: note("pageviews") },
        visitorCell.value,
        { key: "sessions", label: "Sessions", value: count(props.report.totals.sessions), change: delta("sessions"), note: note("sessions") },
        { key: "pages", label: "Pages / session", value: ratio(props.pagesPerSession?.value ?? null), change: props.pagesPerSession?.percent_allowed ? (props.pagesPerSession.change ?? null) : null },
        bounceCell.value,
        share.value ?? { key: "custom_events", label: "Events", value: count(props.report.totals.custom_events), change: delta("custom_events"), note: note("custom_events") },
    ].filter(Boolean).map((item) => ({ ...item, selectable: item.key === 'visitors' ? props.visitors.series.length > 1 : item.key === 'bounce' ? props.bounce.rate !== null && props.bounce.series.length > 1 : !['pages', 'share'].includes(item.key) && !metrics.value[item.key]?.unavailable, active: item.key === metric.value })),
);
const hourly = computed(() => props.period.granularity === "hour");
const bounced = computed(() => metric.value === "bounce");
// Bounce rate and visitors are kept per day, whatever the chart of the rest shows.
const daily = computed(() => (bounced.value ? props.bounce.series.map((point) => ({ date: point.date, value: point.rate })) : metric.value === "visitors" ? props.visitors.series.map((point) => ({ date: point.date, value: point.count })) : null));
const title = computed(() => (props.subject && metric.value === "pageviews" ? `Pageviews ${props.subject}` : `${names[metric.value]} per ${hourly.value && !daily.value ? "hour" : "day"}`));
const dates = computed(() => (daily.value ? daily.value.map((point) => point.date) : props.series.map((point) => point.label ?? point.date)));
const values = computed(() => (daily.value ? daily.value.map((point) => point.value) : props.series.map((point) => point[metric.value])));
const previous = computed(() => (!daily.value && props.comparison?.series?.length ? props.comparison.series.map((point) => point[metric.value]) : null));
</script>
<template>
    <StatStrip :items="strip" @pick="metric = $event" />
    <section class="sect" :aria-label="title">
        <SectionTitle :title="title">
            <template #actions>
                <div v-if="previous" class="sc-legend"><div class="cl-item"><i class="cl-line" />This period</div><div class="cl-item"><i class="cl-line is-ghost" />Previous</div></div>
            </template>
        </SectionTitle>
        <StepChart v-if="!waiting && series.length" :dates="dates" :values="values" :previous="previous" :unit="units[metric][0]" :singular="units[metric][1]" :label="title" :height="300" />
        <SiteState v-else :site="site" :summary="report" />
    </section>
</template>
