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

// A funnel as a staircase: one step per stage, the sessions lost between two stages hatched above the next step.
// The last stage is as wide as the hatching that leads to it.
const props = defineProps({ steps: { type: Array, required: true }, height: { type: Number, default: 340 } });
const TAIL = 0.634;
const first = computed(() => Math.max(1, props.steps[0]?.count ?? 1));
const wide = computed(() => 100 / (props.steps.length - 1 + TAIL));
const left = (index) => index * wide.value;
const level = (index) => (1 - (props.steps[index].count ?? 0) / first.value) * 100;
const values = computed(() => props.steps.map((step) => step.count ?? 0));
// Each step has its own width, so the staircase is drawn by hand from the left edges.
const geometry = computed(() => {
    const box = { x: 0, y: 0, width: 100, height: 100, max: first.value };
    const n = props.steps.length;
    let line = "";
    values.value.forEach((value, index) => {
        const y = (1 - value / first.value) * 100;
        line += `${index === 0 ? "M0" : `V${y.toFixed(2)}`} ${index === 0 ? y.toFixed(2) : ""}H${(index === n - 1 ? 100 : left(index + 1)).toFixed(2)}`;
    });
    void box;

    return line.replace(/M0 (\d)/, "M0 $1");
});
const area = computed(() => `${geometry.value}V100H0Z`);
const hatches = computed(() => props.steps.slice(0, -1).map((step, index) => ({ x: left(index + 1), w: wide.value * TAIL, top: level(index), bottom: level(index + 1) })));
const notes = computed(() =>
    props.steps.slice(0, -1).map((step, index) => {
        const next = props.steps[index + 1];
        return { x: left(index + 1), y: level(index + 1), kept: step.count ? Math.round((next.count / step.count) * 100) : 0, lost: Math.max(0, step.count - next.count) };
    }),
);
void stepArea;
void stepPath;
</script>
<template>
    <figure class="funnel-big" :aria-label="`Funnel: ${steps.map((step) => `${step.label} ${step.count}`).join(', ')}`">
        <div class="fb-plot" :style="{ height: `${height}px` }">
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <defs>
                    <linearGradient id="fb-fade" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0" stop-color="var(--blue)" stop-opacity="0.22" />
                        <stop offset="1" stop-color="var(--blue)" stop-opacity="0" />
                    </linearGradient>
                </defs>
                <path :d="area" fill="url(#fb-fade)" />
                <path :d="geometry" fill="none" class="fb-line" vector-effect="non-scaling-stroke" />
            </svg>
            <i v-for="(hatch, index) in hatches" :key="index" class="fb-hatch" :style="{ left: `${hatch.x}%`, width: `${hatch.w}%`, top: `${hatch.top}%`, height: `${Math.max(0, hatch.bottom - hatch.top)}%` }" aria-hidden="true" />
            <span class="fb-dot" :style="{ left: '100%', top: `${level(steps.length - 1)}%` }" aria-hidden="true" />
            <p v-for="(note, index) in notes" :key="index" class="fb-note" :style="{ left: `${note.x}%`, top: `${note.y}%` }"><b>{{ note.kept }}&nbsp;% continue</b><span>{{ count(note.lost) }} leave</span></p>
        </div>
        <ol class="fb-steps">
            <li v-for="(step, index) in steps" :key="index" :style="{ left: `${left(index)}%` }"><small>{{ index + 1 }}. {{ step.label }}</small><b>{{ count(step.count) }}</b></li>
        </ol>
    </figure>
</template>
