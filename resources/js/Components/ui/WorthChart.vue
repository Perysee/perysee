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
import { stackMax, stackedStepAreas, stepArea, stepPath, endDot } from "../../charts/steps.mjs";
import { niceScale } from "../../home/chart.mjs";
import { worthColors } from "../../charts/worth.mjs";

// The small chart inside the "Worth knowing" card. The card is dark in both themes, so its colours are its own.
const props = defineProps({ chart: { type: Object, required: true } });
const W = 300;
const H = 96;
const counts = (series) => series.data.map((point) => point.count ?? 0);
const all = computed(() => props.chart.series.map(counts));
const label = computed(() => props.chart.series.map((series) => series.label).join(", "));
const type = computed(() => props.chart.type);
const box = (max) => ({ x: 0, y: 4, width: W - 4, height: H - 8, max });

const steps = computed(() => {
    if (type.value !== "steps") return null;
    const max = niceScale(Math.max(1, ...all.value.flat())).max;
    const [current, previous] = all.value;

    return { area: stepArea(current, box(max)), current: stepPath(current, box(max)), previous: previous ? stepPath(previous, box(max)) : "", dot: endDot(current, box(max)) };
});
const stacked = computed(() => {
    if (type.value !== "stacked") return null;
    const layers = all.value;
    const max = stackMax(layers);
    // The first series is drawn at the foot, the darkest; the lighter ones climb above it.
    const paths = stackedStepAreas(layers, box(max));

    const colors = worthColors(props.chart);

    return paths.map((d, index) => ({ d, fill: colors[index] }));
});
const bars = computed(() => {
    if (type.value !== "bars") return null;
    const values = all.value[0];
    const max = Math.max(1, ...values);
    const step = (W - 4) / values.length;

    return values.map((value, index) => {
        const height = (value / max) * (H - 8);
        return { x: index * step + step * 0.12, y: H - 4 - height, w: step * 0.76, h: height };
    });
});
</script>
<template>
    <svg class="worth-chart" :viewBox="`0 0 ${W} ${H}`" role="img" :aria-label="label" width="100%">
        <template v-if="steps">
            <path :d="steps.area" fill="var(--brand-action)" fill-opacity=".28" />
            <path v-if="steps.previous" :d="steps.previous" fill="none" stroke="#5B6678" stroke-width="1.25" />
            <path :d="steps.current" fill="none" stroke="var(--brand-sky)" stroke-width="2" />
            <circle v-if="steps.dot" :cx="steps.dot.x" :cy="steps.dot.y" r="4.5" fill="#FFFFFF" />
        </template>
        <template v-else-if="stacked"><path v-for="(layer, index) in stacked" :key="index" :d="layer.d" :fill="layer.fill" /></template>
        <template v-else-if="bars"><rect v-for="(bar, index) in bars" :key="index" :x="bar.x" :y="bar.y" :width="bar.w" :height="Math.max(bar.h, 0)" fill="var(--brand-sky)" /></template>
    </svg>
</template>
