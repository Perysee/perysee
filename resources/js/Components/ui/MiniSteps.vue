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
import { stepPath } from "../../charts/steps.mjs";
import Delta from "./Delta.vue";

// Small multiples: one cell a name, with its figure, its change and its staircase, all on the same scale.
const props = defineProps({ cells: { type: Array, required: true }, max: { type: Number, default: null } });
const W = 300;
const H = 54;
const peak = computed(() => props.max ?? Math.max(1, ...props.cells.flatMap((cell) => cell.series ?? [])));
const draw = (series) => stepPath(series, { x: 0, y: 3, width: W, height: H - 6, max: peak.value });
</script>
<template>
    <div class="multi">
        <div v-for="cell in cells" :key="cell.key" class="multi-cell">
            <header><b>{{ cell.label }}</b><Delta :value="cell.change ?? null" /></header>
            <strong>{{ count(cell.value) }}</strong>
            <svg v-if="cell.series" :viewBox="`0 0 ${W} ${H}`" preserveAspectRatio="none" role="img" :aria-label="`${cell.label}, day by day`"><path :d="draw(cell.series)" class="mc-line" vector-effect="non-scaling-stroke" /></svg>
        </div>
    </div>
</template>
