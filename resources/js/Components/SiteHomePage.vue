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
import SectionTitle from "./ui/SectionTitle.vue";
import DotMap from "./ui/DotMap.vue";
import ChannelList from "./ui/ChannelList.vue";
import FunnelSteps from "./ui/FunnelSteps.vue";
import RankList from "./ui/RankList.vue";
import WorthKnowing from "./ui/WorthKnowing.vue";
import WorthChart from "./ui/WorthChart.vue";
import HeadlineChart from "./ui/HeadlineChart.vue";
import { ratio } from "../format.mjs";
import { worthLegend } from "../charts/worth.mjs";
import { queryUrl } from "../interface-query.mjs";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "series", "comparison", "countries", "countryCount", "funnels", "topPages", "channels", "pagesPerSession", "worth", "moduleMarkers"]);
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
            <HeadlineChart :website="website" :site-links="siteLinks" :period="period" :report="report" :series="series" :comparison="comparison" :pages-per-session="pagesPerSession" />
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
                <SectionTitle title="Pages" meta="views" />
                <RankList :rows="pages" />
            </section>
        </template>
    </ReportFrame>
</template>
