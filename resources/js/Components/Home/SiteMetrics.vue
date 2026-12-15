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
import Variation from "./Variation.vue";
const props = defineProps({ metrics: { type: Array, required: true } });
// Pageviews lead, with how they moved; sessions and custom events follow on one line.
const lead = computed(() => props.metrics[0]);
const rest = computed(() => props.metrics.slice(1));
</script>
<template>
    <div class="st-metrics">
        <p class="st-lead">
            <b class="st-n">{{ lead.value }}</b>
            <span v-if="lead.variation?.percent" :class="`st-delta is-${lead.variation.direction}`" :title="lead.variation.note"
                ><UIcon :name="lead.variation.direction === 'down' ? 'i-tabler-arrow-down' : 'i-tabler-arrow-up'" class="st-arrow" aria-hidden="true" />{{ lead.variation.percent.replace(/^[+-]/, "") }}<span class="sr-only"> {{ lead.variation.label }}</span></span
            >
        </p>
        <p v-if="!lead.variation?.percent && lead.variation?.reasonText" class="st-delta is-flat st-why" :title="lead.variation.reasonText">
            Not comparable<span class="sr-only">. Previous: {{ lead.variation.previousText }}. {{ lead.variation.reasonText }}</span>
        </p>
        <Variation v-if="!lead.variation?.percent && !lead.variation?.reasonText" :metric="lead" />
        <p class="st-meta">
            <template v-for="(metric, index) in rest" :key="metric.key"
                ><template v-if="index"> · </template><span class="st-m">{{ metric.key === "sessions" ? "Sessions" : "" }} <b>{{ metric.unavailable ? "unavailable" : metric.value }}</b>{{ metric.key === "sessions" ? "" : " events" }}</span
            /></template>
        </p>
    </div>
</template>
