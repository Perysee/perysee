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
import { Link, usePage } from "@inertiajs/vue3";
import { filterHref } from "../report-links.mjs";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import DotMap from "./ui/DotMap.vue";
import ChannelList from "./ui/ChannelList.vue";
import FunnelSteps from "./ui/FunnelSteps.vue";
import RankList from "./ui/RankList.vue";
import WorthKnowing from "./ui/WorthKnowing.vue";
import WorthChart from "./ui/WorthChart.vue";
import HeadlineChart from "./ui/HeadlineChart.vue";
import GettingStarted from "./ui/GettingStarted.vue";
import Delta from "./ui/Delta.vue";
import { count, ratio } from "../format.mjs";
import { worthLegend } from "../charts/worth.mjs";
import { queryUrl } from "../interface-query.mjs";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "series", "comparison", "countries", "countryCount", "funnels", "topPages", "channels", "pagesPerSession", "worth", "moduleMarkers", "gettingStarted", "snippet", "filtered", "signals", "bounce", "visitors", "proxyWarning"]);
const page = usePage();
const to = (url) => queryUrl(url, { from: props.period.from, to: props.period.to });
const subject = computed(() => {
    const filters = props.period.filters ?? {};
    const keys = Object.keys(filters);

    return keys.length === 1 && keys[0] === "source" && filters.source.length === 1 ? `from ${filters.source[0]}` : "for this filter";
});
const filteredCountries = computed(() => (props.filtered?.countries ?? []).map((row) => ({ label: countryName(row.value), value: row.count, change: row.change ?? null })));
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
const pages = computed(() => props.topPages.slice(0, 5).map((row) => ({ label: row.value, value: row.count, change: row.change, action: "Filter", href: filterHref(page.props.currentUrl ?? page.url, page.url, props.period, "path", row.value) })));
import ReportTable from "./ui/ReportTable.vue";
const pageColumns = [{ accessorKey: "value", header: "Page" }, { accessorKey: "count", header: "Views", num: true }, { accessorKey: "change", header: "Change", num: true }];
</script>
<template>
    <ReportFrame v-if="gettingStarted && snippet" title="Home" :period="period" :today="today" :site-links="siteLinks" detail="no data yet" :exportable="false">
        <template #main><GettingStarted part="main" :snippet="snippet" :steps="gettingStarted" :series="series" /></template>
        <template #side><GettingStarted part="side" :snippet="snippet" :steps="gettingStarted" /></template>
    </ReportFrame>
    <ReportFrame v-else-if="filtered" title="Home" :period="period" :today="today" :site-links="siteLinks">
        <template #main>
            <HeadlineChart :visitors="filtered ? null : visitors" :bounce="filtered ? null : bounce" :website="website" :site-links="siteLinks" :period="period" :report="report" :series="series" :comparison="comparison" :pages-per-session="pagesPerSession" :all-views="filtered.allViews" :subject="subject" />
            <section class="sect is-last" aria-label="Pages they read">
                <SectionTitle title="Pages they read" />
                <ReportTable  v-if="topPages.length" :rows="topPages" :columns="pageColumns">
                    <template #count-cell="{ row }">{{ count(row.original.count) }}</template>
                    <template #change-cell="{ row }"><Delta :value="row.original.change ?? null" /></template>
                </ReportTable>
                <p v-else class="rank-empty">No page measured for this filter.</p>
            </section>
        </template>
        <template #side>
            <section class="sect is-first" aria-label="Where they are">
                <SectionTitle title="Where they are" meta="views" />
                <RankList :rows="filteredCountries" />
            </section>
        </template>
    </ReportFrame>
    <ReportFrame v-else title="Home" :period="period" :today="today" :site-links="siteLinks">
        <template #main>
            <div v-if="proxyWarning" class="notice" role="status"><b>Visitors are undercounted.</b> A proxy that is not declared gives every visitor the same address. Check Health.</div>
            <HeadlineChart :visitors="filtered ? null : visitors" :bounce="filtered ? null : bounce" :website="website" :site-links="siteLinks" :period="period" :report="report" :series="series" :comparison="comparison" :pages-per-session="pagesPerSession" />
            <section class="sect is-last" aria-label="Countries">
                <SectionTitle title="Where they are">
                    <template #meta>{{ countryCount }} {{ countryCount === 1 ? "country" : "countries" }}</template>
                </SectionTitle>
                <DotMap v-if="mapRows.length" :rows="mapRows" :target="website.domain" />
                <p v-else class="rank-empty">No country measured in this period.</p>
            </section>
        </template>
        <template #side>
            <section v-if="signals?.length" class="sect is-first" aria-label="To look at">
                <SectionTitle title="To look at" meta="last 7 days" />
                <ul class="divide-y divide-default">
                    <li v-for="signal in signals" :key="signal.key">
                        <Link :href="signal.url" class="flex items-center justify-between gap-3 py-2 text-sm">{{ signal.label }}<UIcon name="i-tabler-arrow-right" class="size-4 text-muted" /></Link>
                    </li>
                </ul>
            </section>
            <section v-if="worth" class="sect" :class="{ 'is-first': !signals?.length }">
                <WorthKnowing :title="worth.title" :body="worth.body" :action="worthAction" :legend="worthLegend(worth.chart)">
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
                <SectionTitle title="Pages" meta="hover a row to filter" />
                <RankList :rows="pages" />
            </section>
        </template>
    </ReportFrame>
</template>
