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
import TrafficChart from "./TrafficChart.vue";
import Delta from "./ui/Delta.vue";
import { changeOf, count } from "../format.mjs";

// The head of a report of counts: the total, its change on the period before, and one point per day.
const props = defineProps({
    report: { type: Object, required: true },
    metric: { type: String, required: true },
    title: { type: String, required: true },
});
const points = computed(() => props.report.series.map((point) => ({ label: point.date, [props.metric]: point.count })));
</script>
<template>
    <UCard class="mb-5">
        <p class="text-sm text-muted">{{ title }}</p>
        <p class="mt-1 flex items-baseline gap-2">
            <span class="text-2xl font-medium tabular-nums">{{ count(report.total) }}</span>
            <Delta :value="changeOf(report.total, report.previous)" inverse />
            <span class="text-xs text-muted">{{ count(report.previous) }} the period before</span>
        </p>
        <TrafficChart v-if="report.series.length > 1" :series="points" :metric="metric" smooth />
    </UCard>
</template>
