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
import { stackMax, stackedStepAreas } from "../../charts/steps.mjs";
import { niceScale } from "../../home/chart.mjs";

// Days stacked as steps, the biggest series at the foot, drawn on the ramp of the map. The legend names every layer
// with its dot, and a table of the figures stands behind the chart for those who read it without seeing it.
const props = defineProps({ series: { type: Array, required: true }, legend: { type: Array, default: () => [] }, label: { type: String, required: true }, height: { type: Number, default: 180 } });
const W = 760;
const TONES = { 1: ["m5"], 2: ["m5", "m4"], 3: ["m5", "m4", "m1"], 4: ["m5", "m4", "m3", "m1"], 5: ["m5", "m4", "m3", "m2", "m1"] };
const tones = computed(() => TONES[Math.min(5, props.series.length)] ?? []);
const layers = computed(() => props.series.map((item) => item.data.map((point) => point.count ?? 0)));
const max = computed(() => niceScale(stackMax(layers.value)).max);
const paths = computed(() => stackedStepAreas(layers.value, { x: 0, y: 0, width: W, height: props.height, max: max.value }));
</script>
<template>
    <figure class="stacked">
        <svg :viewBox="`0 0 ${W} ${height}`" preserveAspectRatio="none" role="img" :aria-label="label" :style="{ height: `${height}px` }">
            <path v-for="(d, index) in paths" :key="index" :d="d" :class="`t-${tones[index]}`" class="st-layer" />
        </svg>
        <figcaption class="dot-legend">
            <span v-for="(item, index) in series" :key="item.key"><i :class="`t-${tones[index]}`" />{{ item.label }}</span>
        </figcaption>
        <table class="sr-only">
            <caption>{{ label }}</caption>
            <thead><tr><th>Day</th><th v-for="item in series" :key="item.key">{{ item.label }}</th></tr></thead>
            <tbody><tr v-for="(point, day) in series[0]?.data ?? []" :key="point.date"><td>{{ point.date }}</td><td v-for="item in series" :key="item.key">{{ item.data[day]?.count ?? 0 }}</td></tr></tbody>
        </table>
    </figure>
</template>
