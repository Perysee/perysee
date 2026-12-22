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
import { dayLabel } from "../../charts/step-option.mjs";
import { stepPath } from "../../charts/steps.mjs";

// A rate day by day on a 0 to 100 axis with its average drawn as a line.
const props = defineProps({ series: { type: Array, required: true }, average: { type: Number, default: null }, height: { type: Number, default: 190 } });
const rates = computed(() => props.series.map((point) => point.rate ?? null));
const top = computed(() => {
    const highest = Math.max(1, ...rates.value.map((rate) => rate ?? 0), props.average ?? 0);
    return [10, 20, 40, 50, 100].find((candidate) => candidate >= highest) ?? 100;
});
const path = computed(() => stepPath(rates.value, { x: 0, y: 0, width: 100, height: 100, max: top.value }));
const at = (value) => `${(1 - value / top.value) * 100}%`;
const ticks = computed(() => [top.value, top.value / 2, 0]);
</script>
<template>
    <figure class="rate-steps">
        <div class="rs-plot" :style="{ height: `${height}px` }">
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" :aria-label="`Conversion rate per day, from ${dayLabel(series[0]?.date)} to ${dayLabel(series.at(-1)?.date)}`">
                <line v-for="tick in ticks" :key="tick" x1="0" x2="100" :y1="(1 - tick / top) * 100" :y2="(1 - tick / top) * 100" class="rs-grid" vector-effect="non-scaling-stroke" />
                <line v-if="average !== null" x1="0" x2="100" :y1="(1 - average / top) * 100" :y2="(1 - average / top) * 100" class="rs-average" vector-effect="non-scaling-stroke" />
                <path :d="path" class="rs-line" vector-effect="non-scaling-stroke" />
            </svg>
            <span v-for="tick in ticks" :key="tick" class="rs-tick" :style="{ top: at(tick) }">{{ tick }}&nbsp;%</span>
        </div>
        <div class="rs-axis"><span>{{ dayLabel(series[0]?.date) }}</span><span>{{ dayLabel(series.at(-1)?.date) }}</span></div>
    </figure>
</template>
