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

// The gap with the same day before: one column a day, blue above zero, red below, on a scale that is the same up and down.
// Colour is never the only signal: the header says on how many days the period is ahead, and the title of each column gives its figure.
const props = defineProps({ days: { type: Array, required: true } });
const peak = computed(() => Math.max(1, ...props.days.map((day) => Math.abs(day.gap))));
const columns = computed(() =>
    props.days.map((day, index) => {
        const share = (Math.abs(day.gap) / peak.value) * 50;
        const width = 100 / props.days.length;

        return { key: day.date, x: index * width + width * 0.1, w: width * 0.8, y: day.gap >= 0 ? 50 - share : 50, h: Math.max(share, day.gap === 0 ? 0 : 0.6), up: day.gap >= 0, title: `${day.date}: ${day.gap > 0 ? "+" : ""}${count(day.gap)}` };
    }),
);
</script>
<template>
    <div class="gap-bars">
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" :aria-label="`Gap with the same day before, from -${peak} to +${peak}`">
            <line x1="0" x2="100" y1="50" y2="50" class="gap-axis" vector-effect="non-scaling-stroke" />
            <rect v-for="column in columns" :key="column.key" :x="column.x" :y="column.y" :width="column.w" :height="column.h" :class="column.up ? 'is-up' : 'is-down'"><title>{{ column.title }}</title></rect>
        </svg>
        <span class="gap-top">+{{ count(peak) }}</span>
        <span class="gap-bottom">-{{ count(peak) }}</span>
    </div>
</template>
