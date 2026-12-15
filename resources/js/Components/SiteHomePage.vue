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
import BentoChart from "./Home/BentoChart.vue";
import SiteState from "./Home/SiteState.vue";
import { figure, isWaiting, siteMetrics } from "../home/metrics.mjs";
import { ageLabel, bars, changedSentence, questionPeriod, rangeLabel, ringArc, sourceGroups, stepBars } from "../home/site-home.mjs";
import AskButton from "./AskButton.vue";
import { bubbles, landDots } from "../home/world-dots.mjs";
import { queryUrl } from "../interface-query.mjs";
import { moduleChartMarkers } from "../continuity.mjs";
const props = defineProps(["website", "siteLinks", "period", "today", "report", "series", "comparison", "sources", "countries", "countryCount", "now", "goal", "funnels", "changed", "moduleMarkers"]);
const metric = ref("pageviews");
const metrics = computed(() => siteMetrics(props.report, props.comparison ?? null));
const lead = computed(() => metrics.value.find((item) => item.key === metric.value));
const names = { pageviews: "Pageviews", sessions: "Sessions", custom_events: "Events" };
// The question each tile asks a module that answers them (the assistant), with the period on screen.
const when = computed(() => questionPeriod(props.period, props.today));
const questions = computed(() => ({
    traffic: `How did my ${names[metric.value].toLowerCase()} change ${when.value}, and why?`,
    countries: `Which countries do my visitors come from ${when.value}?`,
    sources: `Which sources brought visitors ${when.value}, and which ones changed?`,
    funnel: props.funnels?.first ? `How does my funnel "${props.funnels.first.name}" perform ${when.value}?` : "Which funnel should I build for this site?",
    goal: props.goal ? `How is my goal "${props.goal.name}" converting ${when.value}?` : "Which goals should I measure on this site?",
}));
const waiting = computed(() => isWaiting(props.website));
const site = computed(() => ({ ...props.website, tracking_url: props.siteLinks.tracking, verify_url: props.siteLinks.verify }));
// A tile leads to its report for the same dates.
const to = (url) => queryUrl(url, { from: props.period.from, to: props.period.to });
const total = computed(() => props.report.totals.pageviews);
const previousTotal = computed(() => props.comparison?.totals?.[metric.value] ?? null);
// The first visits of a new site are received but not yet consolidated: say when they show instead of a bare zero.
const firstFigures = computed(() => !!props.report.freshness?.pending && total.value === 0 && !previousTotal.value);
const regions = new Intl.DisplayNames(["en"], { type: "region" });
const countryName = (code) => {
    try {
        return regions.of(code) ?? code;
    } catch {
        return code;
    }
};
const topCountries = computed(() => props.countries.slice(0, 4).map((row) => ({ ...row, name: countryName(row.value), share: total.value ? Math.round((row.count / total.value) * 100) : 0 })));
const dots = computed(() => bubbles(props.countries, total.value));
const sourceTotal = computed(() => props.sources.reduce((sum, row) => sum + row.count, 0));
const groups = computed(() => sourceGroups(props.sources, sourceTotal.value));
const heights = computed(() => bars(props.now.minutes));
const sentence = computed(() => changedSentence(props.changed));
const funnel = computed(() => props.funnels.first);
const funnelBars = computed(() => stepBars((funnel.value?.steps ?? []).slice(0, 4), 52));
const eventLabel = (event) => event.label;
</script>
<template>
    <div class="pd sh">
        <div class="sh-grid">
            <section class="sh-tile sh-hero" style="--n: 0" aria-label="Traffic">
                <div class="sh-hero-head">
                    <div>
                        <p class="sh-lab">
                            <Link class="sh-link" :href="to(siteLinks.overview)">{{ names[metric] }} · {{ rangeLabel(period, today) }}</Link
                            ><AskButton card="traffic" :question="questions.traffic" :site="website.id" :period="period" />
                        </p>
                        <p class="sh-big">{{ lead.value }}</p>
                        <p v-if="lead.variation?.percent" class="sh-vs" :title="lead.variation.note">
                            <b :class="`is-${lead.variation.direction}`"
                                ><UIcon :name="lead.variation.direction === 'up' ? 'i-tabler-arrow-up' : 'i-tabler-arrow-down'" class="sh-arrow" aria-hidden="true" />{{ lead.variation.percent.replace(/^[+-]/, "") }}</b
                            >
                            vs previous period<template v-if="previousTotal !== null"> · {{ figure(previousTotal) }}</template
                            ><span class="sr-only">{{ lead.variation.label }}</span>
                        </p>
                        <p v-else-if="firstFigures" class="sh-vs" data-first-figures>Visits received. They are counted at the next consolidation, within a few minutes.</p>
                        <p v-else-if="lead.unavailable" class="sh-vs">Unavailable on this site</p>
                        <p v-else-if="lead.variation?.reasonText" class="sh-vs">Previous: {{ lead.variation.previousText }}. {{ lead.variation.reasonText }}</p>
                    </div>
                    <div class="sh-mets" role="group" aria-label="Metric">
                        <button
                            v-for="item in metrics"
                            :key="item.key"
                            type="button"
                            class="sh-met"
                            :aria-pressed="metric === item.key"
                            @click="metric = item.key"
                        >
                            <small>{{ names[item.key] }}</small>
                            <b>{{ item.value }}</b>
                            <span v-if="item.variation?.percent" :class="`is-${item.variation.direction}`"
                                ><UIcon :name="item.variation.direction === 'up' ? 'i-tabler-arrow-up' : 'i-tabler-arrow-down'" class="sh-arrow" aria-hidden="true" />{{ item.variation.percent.replace(/^[+-]/, "") }}</span
                            >
                        </button>
                    </div>
                </div>
                <BentoChart v-if="!waiting && series.length" :series="series" :previous="comparison?.series" :metric="metric" :name="names[metric]" :notes="moduleChartMarkers(series, moduleMarkers)" />
                <SiteState v-else :site="site" :summary="report" />
            </section>
            <section class="sh-tile sh-live" style="--n: 1" aria-label="Right now">
                <p class="sh-lab"><span class="sh-pulse" aria-hidden="true" /><Link class="sh-link" :href="siteLinks.realtime">Right now</Link><em>last 30 min</em></p>
                <p class="sh-now">{{ figure(now.pageviews) }}</p>
                <p class="sh-sub">pageviews across the site</p>
                <div class="sh-bars" aria-hidden="true">
                    <i v-for="(height, index) in heights" :key="index" class="sh-bar" :style="{ height: `${Math.max(height, 4)}%`, '--i': index }" />
                </div>
                <ul class="sh-feed">
                    <li v-for="(event, index) in now.feed" :key="index" :class="{ 'is-new': event.age < 1 }">
                        <span>{{ ageLabel(event.age) }}</span><span>{{ eventLabel(event) }}</span><span>{{ event.source }}</span>
                    </li>
                    <li v-if="!now.feed.length" class="is-quiet"><span /><span>Nothing in the last 30 minutes</span></li>
                </ul>
            </section>
            <section class="sh-tile sh-map" style="--n: 2" aria-label="Countries">
                <p class="sh-lab">
                    <UIcon name="i-tabler-world" class="sh-icon" aria-hidden="true" /><Link class="sh-link" :href="to(siteLinks.countries)">Where they are</Link
                    ><em>{{ countryCount }} {{ countryCount === 1 ? "country" : "countries" }}</em
                    ><AskButton card="countries" :question="questions.countries" :site="website.id" :period="period" />
                </p>
                <svg viewBox="0 0 1200 470" preserveAspectRatio="xMidYMid meet" role="img" aria-label="World map of visitors">
                    <path :d="landDots" class="sh-land" />
                    <template v-for="(bubble, index) in dots" :key="bubble.code">
                        <circle class="sh-ping" :cx="bubble.x" :cy="bubble.y" :r="bubble.r" :style="{ animationDelay: `${(index * 0.37).toFixed(2)}s` }" />
                        <circle class="sh-bubble" :cx="bubble.x" :cy="bubble.y" :r="bubble.r" :style="{ '--d': `${(index * 0.06).toFixed(2)}s` }" />
                    </template>
                </svg>
                <ul v-if="topCountries.length" class="sh-ctys">
                    <li v-for="row in topCountries" :key="row.value"><b>{{ row.share }} %</b><span>{{ row.name }}</span></li>
                </ul>
                <p v-else class="sh-empty">No country measured in this period.</p>
            </section>
            <section class="sh-tile sh-src" style="--n: 3" aria-label="Sources">
                <p class="sh-lab">
                    <UIcon name="i-tabler-arrow-up-right" class="sh-icon" aria-hidden="true" /><Link class="sh-link" :href="to(siteLinks.sources)">Sources</Link
                    ><em>{{ figure(sourceTotal) }}</em
                    ><AskButton card="sources" :question="questions.sources" :site="website.id" :period="period" />
                </p>
                <template v-if="groups.length">
                    <div class="sh-stack" aria-hidden="true"><i v-for="group in groups" :key="group.label" :class="`sh-tone-${group.tone}`" :style="{ flex: group.count }" /></div>
                    <ul>
                        <li v-for="group in groups.slice(0, 4)" :key="group.label"><i :class="`sh-tone-${group.tone}`" />{{ group.label }}<b>{{ group.share }} %</b></li>
                    </ul>
                </template>
                <p v-else class="sh-empty">No source measured in this period.</p>
            </section>
            <section class="sh-tile sh-fun" style="--n: 4" aria-label="Funnel">
                <p class="sh-lab">
                    <UIcon name="i-tabler-filter" class="sh-icon" aria-hidden="true" /><Link class="sh-link" :href="funnel ? to(funnel.url) : siteLinks.funnels">{{ funnel ? funnel.name : "Funnels" }}</Link
                    ><em>funnel</em
                    ><AskButton card="funnel" :question="questions.funnel" :site="website.id" :period="period" />
                </p>
                <template v-if="funnel && funnel.conversion_rate !== null">
                    <p class="sh-fbig">{{ funnel.conversion_rate }} %<small>converted</small></p>
                    <div class="sh-steps">
                        <div v-for="step in funnelBars" :key="step.label"><i :style="{ height: `${step.height}px` }" /><span>{{ step.label }}</span></div>
                    </div>
                </template>
                <template v-else-if="funnel">
                    <p class="sh-fbig is-text">Not calculated</p>
                    <p class="sh-sub">Open the funnel to calculate it for this period.</p>
                </template>
                <template v-else>
                    <p class="sh-fbig is-text">Build a funnel</p>
                    <p class="sh-sub">See where visitors drop between two pages.</p>
                </template>
            </section>
            <section class="sh-tile sh-goal" style="--n: 5" aria-label="Goal">
                <div class="sh-ring">
                    <svg viewBox="0 0 104 104" aria-hidden="true">
                        <circle cx="52" cy="52" r="44" fill="none" class="sh-ring-bg" stroke-width="10" />
                        <circle cx="52" cy="52" r="44" fill="none" class="sh-ring-fg" stroke-width="10" :stroke-dasharray="ringArc(goal?.rate)" :style="{ '--arc': ringArc(goal?.rate).split(' ')[0] }" />
                    </svg>
                    <b>{{ goal && goal.rate !== null ? `${goal.rate}%` : "—" }}</b>
                </div>
                <div>
                    <p class="sh-lab"><Link class="sh-link" :href="goal ? to(goal.url) : siteLinks.goals">Goal</Link><AskButton card="goal" :question="questions.goal" :site="website.id" :period="period" /></p>
                    <template v-if="goal">
                        <h3>{{ goal.name }}</h3>
                        <p class="sh-sub">{{ goal.conversions === null ? `${figure(goal.hits)} hits` : `${figure(goal.conversions)} conversions` }}</p>
                    </template>
                    <template v-else>
                        <h3>Set a goal</h3>
                        <p class="sh-sub">Count the visits that matter.</p>
                    </template>
                </div>
            </section>
            <section class="sh-tile sh-ins" style="--n: 6" :class="{ 'is-quiet': !sentence }" aria-label="Insight">
                <svg class="sh-star" viewBox="0 0 304 416" aria-hidden="true"><path d="M192 0V96H288V224H224V160H128V64H64V416H0V0H192Z" /></svg>
                <p class="sh-lab">What changed</p>
                <p v-if="sentence" class="sh-msg"><b>{{ sentence.lead }}</b> {{ sentence.rest }}</p>
                <p v-else class="sh-msg">{{ comparison ? "No source moved enough against the previous period." : "Turn on Compare to see what changed." }}</p>
                <Link class="sh-more" :href="to(siteLinks.sources)">See sources <UIcon name="i-tabler-arrow-right" class="sh-arrow" aria-hidden="true" /></Link>
            </section>
        </div>
    </div>
</template>
