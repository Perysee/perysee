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
import { usePage, router, Link } from "@inertiajs/vue3";
import SiteCard from "./Home/SiteCard.vue";
import EmptyState from "./EmptyState.vue";
import { currentRange } from "../period-shift.mjs";
import { figure } from "../home/metrics.mjs";
import { rangeLabel } from "../home/site-home.mjs";
const props = defineProps(["sites", "summaries", "charts", "period", "today", "sitePeriods", "comparisons", "attention", "now"]);
const page = usePage();
// Totals of the sites on screen. With several pages they would be misleading, so they are shown for a single page only.
const sum = (key) => props.sites.data.reduce((total, site) => total + (props.summaries[site.id]?.totals[key] ?? 0), 0);
const single = computed(() => props.sites.data.length > 0 && props.sites.last_page === 1);
// "consolidated Nov 9, 09:17", on the instance's own clock; nothing before the first consolidation.
const consolidated = computed(() =>
    page.props.consolidatedAt
        ? new Intl.DateTimeFormat("en-US", { timeZone: page.props.instanceTimezone || "UTC", month: "short", day: "numeric", hour: "2-digit", minute: "2-digit", hourCycle: "h23" }).format(new Date(page.props.consolidatedAt))
        : null,
);
const card = (site) => ({
    site,
    summary: props.summaries[site.id],
    comparison: props.comparisons?.[site.id] ?? null,
    series: props.charts[site.id],
    period: props.sitePeriods[site.id],
    now: props.now,
});
const visit = (number) => {
    const range = currentRange(page.url, props.period);
    const compare = new URL(page.url, "http://perysee.local").searchParams.get("compare");
    router.get(page.props.links.dashboard, { ...range, ...(compare ? { compare } : {}), page: number });
};
</script>
<template>
    <div class="pd st-page">
        <header class="st-head">
            <div>
                <h1>Sites</h1>
                <p class="st-sub">
                    <b>{{ figure(sites.total) }}</b> {{ sites.total === 1 ? "site" : "sites" }}<template v-if="single">
                        · <b>{{ figure(sum("pageviews")) }}</b> pageviews · <b>{{ figure(sum("custom_events")) }}</b> custom events · {{ rangeLabel(period, today) }}</template
                    ><template v-if="consolidated"> · consolidated {{ consolidated }}</template>
                </p>
            </div>
            <Link class="st-addbtn" :href="page.props.links['sites.create']"><UIcon name="i-tabler-plus" class="st-plus" aria-hidden="true" />Add site</Link>
        </header>
        <div v-for="item in attention ?? []" :key="item.code" class="pd-alert" role="status">
            <UIcon name="i-tabler-alert-triangle" class="pd-icon" aria-hidden="true" /><b>Something needs your attention</b
            ><span>{{ item.message }}</span>
            <Link :href="item.link">Health</Link>
        </div>
        <div v-if="sites.data.length" class="st-grid">
            <SiteCard v-for="(site, index) in sites.data" :key="site.id" v-bind="card(site)" :tone="index" />
            <Link class="st-card st-empty" :href="page.props.links['sites.create']">
                <b>Add a site</b>
                <p>One script tag. Measuring starts at the first pageview.</p>
                <span><UIcon name="i-tabler-plus" class="st-plus" aria-hidden="true" />Add site</span>
            </Link>
        </div>
        <EmptyState
            v-else
            title="Your first insight starts with a site"
            description="Add your website and connect Lueur."
            icon="i-tabler-chart-line"
            :actions="[{ label: 'Add your first site', to: page.props.links['sites.create'], icon: 'i-tabler-plus' }]"
        />
        <div v-if="sites.last_page > 1" class="pd-pages">
            <UPagination :page="sites.current_page" :total="sites.total" :items-per-page="sites.per_page" @update:page="visit" />
        </div>
    </div>
</template>
