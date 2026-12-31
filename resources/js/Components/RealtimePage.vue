<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { router } from "@inertiajs/vue3";
import { count } from "../format.mjs";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import StatStrip from "./ui/StatStrip.vue";

// The reception check: what the collector confirmed in the last fifteen minutes, before any consolidation.
const props = defineProps(["website", "siteLinks", "period", "today", "recent", "receptionTotals"]);
const strip = [
    { key: "events", label: "Events received", value: count(props.receptionTotals.events), active: true },
    { key: "pageviews", label: "Pageviews", value: count(props.receptionTotals.pageviews) },
    { key: "custom", label: "Custom events", value: count(props.receptionTotals.custom_events) },
];
</script>
<template>
    <ReportFrame single title="Recent activity" :period="period" :today="today" :site-links="siteLinks" :periods="false" :filter="false" :exportable="false" detail="last 15 minutes, before consolidation">
        <template #main>
            <StatStrip :items="strip" />
            <section class="sect is-last" aria-label="Latest events">
                <SectionTitle title="Latest events" meta="latest 100 · no visitor identifiers">
                    <template #actions><UButton color="neutral" variant="outline" size="sm" @click="router.reload({ preserveScroll: true })">Refresh</UButton></template>
                </SectionTitle>
                <table v-if="recent?.length" class="dtable">
                    <thead><tr><th scope="col">Event</th><th scope="col">Page</th><th scope="col" class="is-num">Received (UTC)</th></tr></thead>
                    <tbody><tr v-for="(row, index) in recent" :key="index"><th scope="row">{{ row.event_name || "Pageview" }}</th><td>{{ row.path }}</td><td class="is-num">{{ row.received_at }}</td></tr></tbody>
                </table>
                <p v-else class="rank-empty">No events received in the last fifteen minutes.</p>
            </section>
        </template>
    </ReportFrame>
</template>
