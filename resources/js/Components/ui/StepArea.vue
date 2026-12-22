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
import { count } from "../../format.mjs";
import { stepArea, stepPath } from "../../charts/steps.mjs";

// A small staircase for a cycle (the week, the day): its highest step is named with its figure, the dot of the present
// is replaced here by a dot on that step, since a cycle has no "now".
const props = defineProps({
    values: { type: Array, required: true },
    labels: { type: Array, required: true },
    // Which steps carry their label under the axis.
    every: { type: Number, default: 1 },
    unit: { type: String, default: "" },
    title: { type: String, required: true },
});
const uid = `sa-${props.title.toLowerCase().replace(/[^a-z0-9]+/g, "-")}`;
const W = 600;
const H = 120;
const box = computed(() => ({ x: 0, y: 14, width: W, height: H - 14, max: Math.max(1, ...props.values) }));
const peak = computed(() => props.values.indexOf(Math.max(...props.values)));
const step = computed(() => W / props.values.length);
const peakAt = computed(() => ({ left: `${((peak.value + 0.5) / props.values.length) * 100}%`, top: `${((H - 14 - (props.values[peak.value] / box.value.max) * (H - 14) + 14) / H) * 100}%` }));
const shown = computed(() => props.labels.map((text, index) => ({ text, index })).filter((item) => item.index % props.every === 0));
const flip = computed(() => (peak.value + 0.5) / props.values.length > 0.8);
</script>
<template>
    <div class="step-area">
        <div class="sa-plot">
            <svg :viewBox="`0 0 ${W} ${H}`" preserveAspectRatio="none" role="img" :aria-label="`${title}, highest at ${labels[peak]} with ${count(values[peak])}${unit}`">
                <defs>
                    <linearGradient :id="uid" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="var(--blue)" stop-opacity="0.22" />
                        <stop offset="1" stop-color="var(--blue)" stop-opacity="0" />
                    </linearGradient>
                </defs>
                <path :d="stepArea(values, box)" :fill="`url(#${uid})`" />
                <path :d="stepPath(values, box)" fill="none" stroke="var(--blue)" stroke-width="2" vector-effect="non-scaling-stroke" />
            </svg>
            <span class="sa-dot" :style="peakAt" aria-hidden="true" />
            <span class="sa-peak" :class="{ 'is-flip': flip }" :style="{ left: peakAt.left, top: peakAt.top }">{{ count(values[peak]) }}{{ unit }}</span>
        </div>
        <div class="sa-axis"><span v-for="item in shown" :key="item.index" :style="{ left: `${((item.index + 0.5) / values.length) * 100}%` }">{{ item.text }}</span></div>
    </div>
</template>
