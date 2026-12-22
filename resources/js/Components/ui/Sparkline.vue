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
import { stepArea, stepPath, endDot } from "../../charts/steps.mjs";

// A line the size of a word: one step per day, the dot of the present at its end. All the lines of a table can share
// one scale (`max`) so that they compare.
const props = defineProps({
    values: { type: Array, required: true },
    width: { type: Number, default: 72 },
    height: { type: Number, default: 20 },
    max: { type: Number, default: null },
    tone: { type: String, default: "ghost" },
    fill: { type: Boolean, default: false },
    dot: { type: Boolean, default: true },
    label: { type: String, default: "" },
});
const box = computed(() => {
    const top = props.max ?? Math.max(1, ...props.values.map((value) => value ?? 0));
    return { x: 1, y: 1.5, width: props.width - 5, height: props.height - 3, max: top };
});
const line = computed(() => stepPath(props.values, box.value));
const area = computed(() => (props.fill ? stepArea(props.values, box.value) : ""));
const end = computed(() => (props.dot ? endDot(props.values, box.value) : null));
</script>
<template>
    <svg class="spark" :class="`is-${tone}`" :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" :role="label ? 'img' : undefined" :aria-label="label || undefined" :aria-hidden="label ? undefined : 'true'">
        <path v-if="area" class="area" :d="area" />
        <path class="line" :d="line" />
        <circle v-if="end" class="dot" :cx="end.x" :cy="end.y" r="2" />
    </svg>
</template>
