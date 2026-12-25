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
import { smoothArea, smoothLine } from "../../home/chart.mjs";
const props = defineProps({ series: { type: Array, required: true }, label: { type: String, default: "Pageviews trend" } });
const paths = computed(() => {
    const values = props.series.map((point) => point.pageviews ?? null);
    const max = Math.max(1, ...values) * 1.1;
    return { area: smoothArea(values, 300, 72, max), line: smoothLine(values, 300, 72, max) };
});
</script>
<template>
    <svg class="st-spark" viewBox="0 0 300 72" preserveAspectRatio="none" role="img" :aria-label="label">
        <path :d="paths.area" fill="var(--ui-primary)" fill-opacity="0.1" />
        <path :d="paths.line" fill="none" stroke="var(--ui-primary)" stroke-width="1.5" stroke-linecap="round" vector-effect="non-scaling-stroke" />
    </svg>
</template>
