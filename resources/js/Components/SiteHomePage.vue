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
import { Link } from "@inertiajs/vue3";
import ReportFrame from "./ui/ReportFrame.vue";
import StatStrip from "./ui/StatStrip.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import StepChart from "./ui/StepChart.vue";
import DotMap from "./ui/DotMap.vue";
import ChannelList from "./ui/ChannelList.vue";
import FunnelSteps from "./ui/FunnelSteps.vue";
import RankList from "./ui/RankList.vue";
import WorthKnowing from "./ui/WorthKnowing.vue";
import WorthChart from "./ui/WorthChart.vue";
import SiteState from "./Home/SiteState.vue";
import { isWaiting, siteMetrics } from "../home/metrics.mjs";
import { changeOf, count, ratio } from "../format.mjs";
import { queryUrl } from "../interface-query.mjs";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "series", "comparison", "countries", "countryCount", "funnels", "topPages", "channels", "pagesPerSession", "worth", "moduleMarkers"]);
const metric = ref("pageviews");
const names = { pageviews: "Pageviews", sessions: "Sessions", custom_events: "Events" };
const units = { pageviews: ["views", "view"], sessions: ["sessions", "session"], custom_events: ["events", "event"] };
const waiting = computed(() => isWaiting(props.website));
const site = computed(() => ({ ...props.website, tracking_url: props.siteLinks.tracking, verify_url: props.siteLinks.verify }));
const metrics = computed(() => Object.fromEntries(siteMetrics(props.report, props.comparison ?? null).map((item) => [item.key, item])));
const delta = (key) => {
    const item = metrics.value[key];
    return item?.variation?.percent ? changeOf(props.report.totals[key], props.comparison?.totals?.[key]) : null;
};
const note = (key) => (metrics.value[key]?.unavailable ? "Unavailable on this site" : metrics.value[key]?.variation?.percent ? "" : (metrics.value[key]?.variation?.reasonText ?? ""));
const strip = computed(() => [
    { key: "pageviews", label: "Pageviews", value: count(props.report.totals.pageviews), change: delta("pageviews"), note: note("pageviews") },
    { key: "sessions", label: "Sessions", value: count(props.report.totals.sessions), change: delta("sessions"), note: note("sessions") },
    {
        key: "pages",
        label: "Pages / session",
        value: ratio(props.pagesPerSession?.value ?? null),
        change: props.pagesPerSession?.percent_allowed ? (props.pagesPerSession.change ?? null) : null,
        selectable: false,
    },
    { key: "custom_events", label: "Events", value: count(props.report.totals.custom_events), change: delta("custom_events"), note: note("custom_events") },
].map((item) => ({ ...item, selectable: item.key !== "pages" && !metrics.value[item.key]?.unavailable, active: item.key === metric.value })));
const hourly = computed(() => props.period.granularity === "hour");
const dates = computed(() => props.series.map((point) => point.label ?? point.date));
const values = computed(() => props.series.map((point) => point[metric.value]));
const previous = computed(() => (props.comparison?.series?.length ? props.comparison.series.map((point) => point[metric.value]) : null));
const to = (url) => queryUrl(url, { from: props.period.from, to: props.period.to });
const funnel = computed(() => props.funnels?.first);
const funnelSteps = computed(() => (funnel.value?.steps ?? []).slice(0, 4));
const regions = new Intl.DisplayNames(["en"], { type: "region" });
const countryName = (code) => {
    try {
        return regions.of(code) ?? code;
    } catch {
        return code;
    }
};
const mapRows = computed(() => props.countries.filter((row) => /^[A-Z]{2}$/.test(row.value)));
const worthAction = computed(() => (props.worth?.action ? { label: props.worth.action.label, href: props.worth.action.url } : null));
const pages = computed(() => props.topPages.slice(0, 5).map((row) => ({ label: row.value, value: row.count, change: row.change, href: to(props.siteLinks.pages ?? props.siteLinks.overview) })));
</script>
<template>
    <ReportFrame title="Home" :period="period" :today="today" :site-links="siteLinks">
        <template #main>
            <StatStrip :items="strip" @pick="metric = $event" />
            <section class="sect" aria-labelledby="chart-title">
                <SectionTitle :title="`${names[metric]} per ${hourly ? 'hour' : 'day'}`">
                    <template #actions>
                        <div v-if="previous" class="sc-legend"><div class="cl-item"><i class="cl-line" />This period</div><div class="cl-item"><i class="cl-line is-ghost" />Previous</div></div>
                    </template>
                </SectionTitle>
                <StepChart v-if="!waiting && series.length" :dates="dates" :values="values" :previous="previous" :unit="units[metric][0]" :singular="units[metric][1]" :label="`${names[metric]} per ${hourly ? 'hour' : 'day'}`" />
                <SiteState v-else :site="site" :summary="report" />
            </section>
            <section class="sect is-last" aria-label="Countries">
                <SectionTitle title="Where they are">
                    <template #meta>{{ countryCount }} {{ countryCount === 1 ? "country" : "countries" }}</template>
                </SectionTitle>
                <DotMap v-if="mapRows.length" :rows="mapRows" />
                <p v-else class="rank-empty">No country measured in this period.</p>
            </section>
        </template>
        <template #side>
            <section v-if="worth" class="sect is-first">
                <WorthKnowing :title="worth.title" :body="worth.body" :action="worthAction" :legend="(worth.chart?.legend ?? []).map((item, index) => ({ label: item.label, color: index ? '#5B6678' : '#4791DA' }))">
                    <WorthChart v-if="worth.chart" :chart="worth.chart" />
                </WorthKnowing>
            </section>
            <section class="sect" aria-label="Sources">
                <SectionTitle title="Sources" />
                <ChannelList :channels="channels" />
            </section>
            <section v-if="funnel && funnel.conversion_rate !== null && funnelSteps.length" class="sect" aria-label="Funnel">
                <SectionTitle :title="funnel.name"><template #meta><b>{{ ratio(funnel.conversion_rate, 1) }}&nbsp;%</b> convert</template></SectionTitle>
                <FunnelSteps :steps="funnelSteps" />
            </section>
            <section v-else-if="funnel" class="sect" aria-label="Funnel">
                <SectionTitle :title="funnel.name" />
                <p class="rank-empty">Not calculated for this period. <Link :href="to(funnel.url)">Open the funnel</Link> to calculate it.</p>
            </section>
            <section class="sect" aria-label="Pages">
                <SectionTitle title="Pages" meta="views" />
                <RankList :rows="pages" />
            </section>
        </template>
    </ReportFrame>
</template>
