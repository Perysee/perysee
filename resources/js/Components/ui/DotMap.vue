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
import { anchorOf, placeLabels, tintPaths } from "../../charts/dot-map.mjs";
import { countryDots } from "../../home/world-dots.generated.mjs";
import { count } from "../../format.mjs";

// The world as small squares, one per ten degrees of land, tinted by the views of each country on a six-step ramp.
// With `callouts`, the busiest countries are named on the map with their figure; with `hrefOf`, a country leads to
// the report filtered on it.
const props = defineProps({
    rows: { type: Array, required: true },
    label: { type: String, default: "World map of the views by country" },
    callouts: { type: Number, default: 0 },
    nameOf: { type: Function, default: (code) => code },
    hrefOf: { type: Function, default: null },
});
const paths = computed(() => tintPaths(props.rows));
const known = computed(() => props.rows.filter((row) => countryDots[row.value]));
const labels = computed(() => {
    if (!props.callouts) return [];
    const top = [...known.value].sort((a, b) => b.count - a.count).slice(0, props.callouts);
    const placed = placeLabels(top.map((row) => ({ code: row.value, anchor: anchorOf(row.value) })));

    return placed.map((label) => ({ ...label, name: props.nameOf(label.code), count: count(top.find((row) => row.value === label.code).count) }));
});
</script>
<template>
    <div class="dotmap">
        <svg viewBox="0 0 1200 470" preserveAspectRatio="xMidYMid meet" role="img" :aria-label="label" width="100%">
            <path v-for="(d, level) in paths" :key="level" :d="d" :class="`m${level}`" />
            <template v-if="hrefOf">
                <a v-for="row in known" :key="row.value" :href="hrefOf(row.value)" class="dm-hit"><title>{{ nameOf(row.value) }}</title><path :d="countryDots[row.value]" /></a>
            </template>
            <g v-for="item in labels" :key="item.code" class="dm-callout">
                <line :x1="item.line.x" :y1="item.line.y" :x2="item.anchor.x" :y2="item.anchor.y" />
                <circle :cx="item.anchor.x" :cy="item.anchor.y" r="3.5" />
                <a :href="hrefOf ? hrefOf(item.code) : undefined">
                    <rect :x="item.rect.x" :y="item.rect.y" :width="item.rect.w" :height="item.rect.h" rx="7" />
                    <text :x="item.rect.x + 10" :y="item.rect.y + 20" class="dm-name">{{ item.name }}</text>
                    <text :x="item.rect.x + 10" :y="item.rect.y + 41" class="dm-count">{{ item.count }}</text>
                </a>
            </g>
        </svg>
        <div class="dotmap-legend">Fewer<i v-for="level in 5" :key="level" :class="`m${level}`" />More</div>
    </div>
</template>
