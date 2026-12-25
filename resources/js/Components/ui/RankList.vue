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
import Delta from "./Delta.vue";
import Sparkline from "./Sparkline.vue";

// A ranking: a soft bar behind each row, as long as the row is against the first. No notch, radius 5.
const props = defineProps({
    rows: { type: Array, required: true },
    // row: { label, value, share?, change?, series?, href?, color?, extra? }
    valueKey: { type: String, default: "value" },
    format: { type: Function, default: null },
    dots: { type: Boolean, default: false },
    sparks: { type: Boolean, default: false },
    empty: { type: String, default: "Nothing to show for this period." },
});
const top = computed(() => Math.max(1, ...props.rows.map((row) => row[props.valueKey] ?? 0)));
const shared = computed(() => Math.max(1, ...props.rows.flatMap((row) => row.series ?? [])));
const shown = (row) => (props.format ? props.format(row) : count(row[props.valueKey]));
// The longest bar stops short of the figures, at 68 % of the row.
const width = (row) => `${Math.max(2, ((row[props.valueKey] ?? 0) / top.value) * 68).toFixed(1)}%`;
</script>
<template>
    <ol v-if="rows.length" class="rank">
        <li v-for="row in rows" :key="row.key ?? row.label" :class="{ 'has-dot': dots }">
            <component :is="row.href ? 'a' : 'div'" class="rank-row" :href="row.href" @click="row.onClick && row.onClick($event)">
                <span v-if="!dots" class="rank-bar" :style="{ width: width(row) }" />
                <i v-if="dots" class="rank-dot" :style="{ background: row.color }" />
                <span class="rank-label" :title="row.label">{{ row.label }}</span>
                <Sparkline v-if="sparks && row.series" class="rank-spark" :values="row.series" :max="shared" tone="ghost" />
                <small v-if="row.extra" class="relative ml-auto whitespace-nowrap text-muted">{{ row.extra }}</small>
                <b class="rank-value" :class="{ '!ml-0': row.extra }">{{ shown(row) }}</b>
                <span class="rank-change"><Delta :value="row.change ?? null" /></span>
                <span v-if="row.action" class="rank-action" aria-hidden="true">{{ row.action }}</span>
            </component>
        </li>
    </ol>
    <p v-else class="rank-empty">{{ empty }}</p>
</template>
