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
import DotMap from "./ui/DotMap.vue";
import MiniSteps from "./ui/MiniSteps.vue";
import RankList from "./ui/RankList.vue";
import WorthKnowing from "./ui/WorthKnowing.vue";
import WorthChart from "./ui/WorthChart.vue";
import { worthLegend } from "../charts/worth.mjs";
import { filterHref } from "../report-links.mjs";

// Countries: the world with its busiest countries named, each country day by day on one scale, and what the country
// the reader looks at reads and where it comes from.
const props = defineProps(["website", "siteLinks", "period", "today", "dimensionReport", "countryDetail", "worth", "section"]);
const page = usePage();
const regions = new Intl.DisplayNames(["en"], { type: "region" });
const nameOf = (code) => {
    try {
        return /^[A-Z]{2}$/.test(code) ? (regions.of(code) ?? code) : code;
    } catch {
        return code;
    }
};
const rows = computed(() => (props.dimensionReport?.data ?? []).filter((row) => /^[A-Z]{2}$/.test(row.value)));
const href = (code) => filterHref(page.props.currentUrl ?? page.url, page.url, props.period, "country", code);
const ranking = computed(() => rows.value.map((row) => ({ label: nameOf(row.value), value: row.count, change: row.change, href: href(row.value) })));
const cells = computed(() => rows.value.filter((row) => row.series).slice(0, 8).map((row) => ({ key: row.value, label: nameOf(row.value), value: row.count, change: row.change, series: row.series })));
const detail = computed(() => props.countryDetail);
const pagesRead = computed(() => (detail.value?.pages ?? []).map((row) => ({ label: row.value, value: row.count })));
const arrives = computed(() => (detail.value?.arrivesFrom ?? []).map((row) => ({ label: row.value === "Direct" ? "Direct" : (row.label ?? row.value), value: row.count })));
const worthAction = computed(() => (props.worth?.action ? { label: props.worth.action.label, href: props.worth.action.url } : null));
</script>
<template>
    <ReportFrame title="Countries" :period="period" :today="today" :site-links="siteLinks" export-dimension="country" active-dimension="country">
        <template #main>
            <section class="sect" aria-label="World">
                <SectionTitle title="World" meta="click a country to filter" />
                <DotMap v-if="rows.length" :rows="rows" :callouts="5" :name-of="nameOf" :href-of="href" :target="website?.domain" />
                <p v-else class="rank-empty">No country measured in this period.</p>
            </section>
            <section v-if="cells.length" class="sect" aria-label="Day by day">
                <SectionTitle title="Day by day" meta="same scale" />
                <MiniSteps :cells="cells" />
            </section>
            <div v-if="detail" class="split">
                <section class="sect is-last" aria-label="Pages read">
                    <SectionTitle title="Pages read" :meta="detail.name" />
                    <RankList :rows="pagesRead" />
                </section>
                <section class="sect is-last" aria-label="Arrives from">
                    <SectionTitle title="Arrives from" :meta="detail.name" />
                    <RankList :rows="arrives" />
                </section>
            </div>
        </template>
        <template #side>
            <section v-if="worth" class="sect is-first">
                <WorthKnowing :title="worth.title" :body="worth.body" :action="worthAction" :legend="worthLegend(worth.chart)">
                    <WorthChart v-if="worth.chart" :chart="worth.chart" />
                </WorthKnowing>
            </section>
            <section class="sect" aria-label="Ranking">
                <SectionTitle title="Ranking" meta="views" />
                <RankList :rows="ranking" />
            </section>
        </template>
    </ReportFrame>
</template>
