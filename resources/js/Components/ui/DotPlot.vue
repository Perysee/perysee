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

// Rows against an average: a dot to the right of the line is above it (blue), to the left below it (red), and within
// two points of it the dot is grey. The figure is written as well, so the colour is never the only signal.
const props = defineProps({ rows: { type: Array, required: true }, average: { type: Number, required: true } });
const items = computed(() =>
    props.rows.map((row) => {
        const diff = (row.rate ?? props.average) - props.average;
        return { ...row, left: `${50 + Math.max(-50, Math.min(50, diff * 2))}%`, tone: row.rate === null ? "none" : diff > 2 ? "up" : diff < -2 ? "down" : "flat", hint: `${row.rate === null ? "no rate" : `${row.rate} %`}, ${diff >= 0 ? "+" : ""}${diff.toFixed(1)} points against the average` };
    }),
);
</script>
<template>
    <ul class="dotplot">
        <li v-for="row in items" :key="row.key" :title="row.hint">
            <span class="dp-name">{{ row.label }}<small>{{ count(row.entries) }}</small></span>
            <span class="dp-track" aria-hidden="true"><i class="dp-mark" /><i class="dp-dot" :class="`is-${row.tone}`" :style="{ left: row.left }" /></span>
            <b>{{ row.rate === null ? "—" : `${Math.round(row.rate)} %` }}</b>
        </li>
    </ul>
</template>
