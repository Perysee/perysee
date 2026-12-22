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
import { worthColors } from "../../charts/worth.mjs";

// Two or more parts of a whole as one bar inside the dark card; the part marked "lost" is hatched.
const props = defineProps({ chart: { type: Object, required: true } });
const colors = computed(() => worthColors(props.chart));
const total = computed(() => Math.max(1, props.chart.series.reduce((sum, series) => sum + series.value, 0)));
const parts = computed(() => props.chart.series.map((series, index) => ({ ...series, width: `${(series.value / total.value) * 100}%`, color: colors.value[index], lost: series.key === "lost" })));
</script>
<template>
    <div class="wsplit" role="img" :aria-label="parts.map((part) => `${part.label}: ${part.value}`).join(', ')">
        <span v-for="part in parts" :key="part.key" :class="{ 'is-lost': part.lost }" :style="{ width: part.width, background: part.lost ? undefined : part.color }">
            <b>{{ count(part.value) }}</b>
        </span>
    </div>
</template>
