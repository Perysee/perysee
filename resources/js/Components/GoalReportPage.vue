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
import { router, usePage } from "@inertiajs/vue3";
import { confirmAction } from "../confirm.mjs";
import { queryUrl, reportFilters } from "../interface-query.mjs";
import { formatMoney } from "../event-values.mjs";
import { count as figure } from "../format.mjs";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import StatStrip from "./ui/StatStrip.vue";
import StepChart from "./ui/StepChart.vue";
import RankList from "./ui/RankList.vue";
import GoalEditor from "./GoalEditor.vue";
import TargetBar from "./TargetBar.vue";

const props = defineProps(["website", "siteLinks", "canUpdate", "can", "period", "today", "goal", "definition", "report", "version", "versions", "target", "targetUrl", "updateUrl", "previewUrl", "archiveUrl", "exportUrl", "schedulerStopped"]);
const page = usePage();
const editing = ref(false);
const sessions = computed(() => props.report.mode === "sessions");
const metric = computed(() => (sessions.value ? "conversions" : "hits"));
const unavailable = (value) => value === null || value === undefined;
const valued = computed(() => (props.report.amounts?.valued_hits || 0) > 0);
const money = (value) => formatMoney(value, props.report.amounts?.currency);
const what = computed(() => (props.definition.type === "event" ? `Event ${props.definition.value}` : `${{ prefix: "Page starts with ", wildcard: "Page matches " }[props.definition.match_mode] ?? "Page "}${props.definition.value}`));
const detail = computed(() => [what.value, props.definition.threshold > 1 ? `Reached on hit ${props.definition.threshold}` : null].filter(Boolean).join(", "));
const strip = computed(() => [
    { key: "main", label: sessions.value ? "Conversions" : "Goal hits", value: unavailable(props.report.totals[metric.value]) ? "Unavailable" : figure(props.report.totals[metric.value]), active: true },
    ...(sessions.value
        ? [
              { key: "sessions", label: "Sessions", value: unavailable(props.report.totals.sessions) ? "Unavailable" : figure(props.report.totals.sessions) },
              { key: "rate", label: "Conversion rate", value: unavailable(props.report.totals.rate) ? "Unavailable" : `${props.report.totals.rate} %` },
          ]
        : []),
    ...(valued.value ? [{ key: "value", label: "Value", value: money(props.report.amounts.total) }, { key: "average", label: "Average value", value: money(props.report.amounts.average) }] : []),
]);
const dates = computed(() => props.report.series.map((point) => point.date ?? point.label));
const values = computed(() => props.report.series.map((point) => point[metric.value]));
const groups = [{ key: "source", title: "Source" }, { key: "campaign", title: "Campaign" }, { key: "country", title: "Country" }, { key: "device", title: "Device" }];
const regions = new Intl.DisplayNames(["en"], { type: "region" });
const name = (key, label) => {
    if (key !== "country" || !/^[A-Z]{2}$/.test(label)) return label;
    try {
        return regions.of(label) ?? label;
    } catch {
        return label;
    }
};
const rows = (key) => props.report.breakdown[key].slice(0, 6).map((row) => ({ key: row.label, label: name(key, row.label), value: row[metric.value] ?? 0 }));
const navigate = (extras) => router.get(queryUrl(page.props.currentUrl, { ...reportFilters(page.url), from: props.period.from, to: props.period.to, version: props.version, ...extras }));
const archive = async () => {
    if (await confirmAction({ title: "Archive this goal?", description: "Its figures remain available.", confirmLabel: "Archive" })) router.delete(props.archiveUrl);
};
const manage = computed(() => props.can?.manageMeasurement && !props.goal.archived_at);
const monthly = ref(props.target?.monthly ?? "");
const saveTarget = () => router.put(props.targetUrl, { monthly: monthly.value === "" ? null : monthly.value }, { preserveScroll: true });
</script>
<template>
    <ReportFrame :title="goal.name" :period="period" :today="today" :site-links="siteLinks" :detail="detail" :exportable="false">
        <template #main>
            <div v-if="schedulerStopped" class="notice is-error" role="alert"><b>The scheduler is not running.</b> Goals are counted by the scheduler: until it runs again, these figures stay as they are. Check Health.</div>
            <div v-if="!sessions" class="notice" role="status"><b>Session measurement required.</b> Conversions and the conversion rate need session measurement. In pageview mode only the hits on the goal are counted. Session measurement remains subject to your consent configuration. <a v-if="canUpdate && siteLinks?.edit" :href="siteLinks.edit">Site settings</a></div>
            <div v-if="report.coverage.status !== 'available'" class="notice" role="status"><b>{{ report.coverage.status === "rebuilding" ? "Figures being rebuilt." : "Partial coverage." }}</b> {{ report.coverage.message }}</div>
            <section v-if="editing" class="sect is-first"><GoalEditor :initial="{ ...definition, name: goal.name }" :url="updateUrl" :preview-url="previewUrl" :editing="true" @saved="editing = false" /></section>
            <StatStrip :items="strip" />
            <section class="sect" :aria-label="`${sessions ? 'Conversions' : 'Goal hits'} over time`">
                <SectionTitle :title="`${sessions ? 'Conversions' : 'Goal hits'} per day`" />
                <StepChart :dates="dates" :values="values" :unit="sessions ? 'conversions' : 'hits'" :singular="sessions ? 'conversion' : 'hit'" :label="`${goal.name} per day`" />
                <p v-if="valued" class="gr-note">Value adds up every hit that carried one, so a session that orders twice counts two orders but one conversion. Amounts are as sent by your site, in {{ report.amounts.currency || "the currency of your site" }}, not converted and not an accounting record.</p>
            </section>
        </template>
        <template #side>
            <section class="sect is-first" aria-label="This goal">
                <SectionTitle title="This goal" />
                <label v-if="versions.length > 1" class="fn-version">Version
                    <USelect :model-value="Number(version)" size="sm" aria-label="Version" :items="versions.map((value) => ({ value: Number(value), label: `Version ${value}` }))" @update:model-value="navigate({ version: $event })" />
                </label>
                <div class="fn-actions">
                    <UButton color="neutral" variant="outline" size="sm" v-if="siteLinks?.goals" external :to="queryUrl(siteLinks.goals, { from: period.from, to: period.to })">All goals</UButton>
                    <UButton color="neutral" variant="outline" size="sm" external :to="exportUrl" download>Export CSV</UButton>
                    <template v-if="manage"><UButton color="neutral" variant="outline" size="sm" @click="editing = !editing">Edit goal</UButton><UButton color="neutral" variant="outline" size="sm" @click="archive">Archive</UButton></template>
                </div>
            </section>
            <section v-if="target || manage" class="sect" aria-label="Monthly target">
                <SectionTitle title="Monthly target" />
                <TargetBar v-if="target" :target="target" />
                <form v-if="manage" class="mt-3 flex gap-2" @submit.prevent="saveTarget">
                    <UInput v-model="monthly" type="number" min="1" :placeholder="sessions ? 'Conversions per month' : 'Hits per month'" aria-label="Monthly target" class="flex-1" />
                    <UButton type="submit" label="Save" color="neutral" variant="outline" />
                </form>
                <p v-if="manage" class="side-note">Leave empty for no target.</p>
            </section>
            <section v-for="group in groups" :key="group.key" class="sect" :aria-label="`By ${group.title.toLowerCase()}`">
                <SectionTitle :title="`By ${group.title.toLowerCase()}`" :meta="`${sessions ? 'conversions' : 'hits'} · first touch`" />
                <RankList :rows="rows(group.key)" :empty="`No ${sessions ? 'conversion' : 'hit'} with a known ${group.title.toLowerCase()} in this selection.`" />
            </section>
        </template>
    </ReportFrame>
</template>
