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
import { stepArea, stepPath, endDot } from "../../charts/steps.mjs";

// A funnel as a staircase: one step per stage, the sessions of each written under it.
const props = defineProps({ steps: { type: Array, required: true } });
const W = 340;
const H = 88;
const box = computed(() => ({ x: 0, y: 8, width: W, height: H - 16, max: Math.max(1, ...props.steps.map((step) => step.count)) }));
const values = computed(() => props.steps.map((step) => step.count));
// The end dot sits at the end of the last step, on its line.
const dot = computed(() => endDot(values.value, box.value));
const at = (index) => ((W / props.steps.length) * index).toFixed(1);
</script>
<template>
    <svg class="funnel-steps" :viewBox="`0 0 ${W} 122`" width="100%" role="img" :aria-label="`Funnel ${values.join(', ')}`">
        <defs>
            <linearGradient id="funnel-fade" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="var(--blue)" stop-opacity="0.22" />
                <stop offset="1" stop-color="var(--blue)" stop-opacity="0" />
            </linearGradient>
        </defs>
        <path :d="stepArea(values, box)" fill="url(#funnel-fade)" />
        <path :d="stepPath(values, box)" fill="none" stroke="var(--blue)" stroke-width="2" />
        <circle v-if="dot" :cx="dot.x - 5" :cy="dot.y" r="4.5" fill="var(--blue)" stroke="var(--panel)" stroke-width="2.5" />
        <template v-for="(step, index) in steps" :key="index">
            <text :x="at(index)" y="104" class="fs-label">{{ step.label }}</text>
            <text :x="at(index)" y="119" class="fs-count">{{ count(step.count) }}</text>
        </template>
    </svg>
</template>
