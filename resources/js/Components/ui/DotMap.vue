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
    // Arcs flying from the busiest countries to the site, like a live threat map: the visits of the period, replayed.
    flights: { type: Number, default: 7 },
    target: { type: String, default: "" },
});
const paths = computed(() => tintPaths(props.rows));
const known = computed(() => props.rows.filter((row) => countryDots[row.value]));
// Where the arcs land: open ocean, so the node never hides a country.
const hub = { x: 548, y: 322 };
const arcs = computed(() => {
    const top = [...known.value].sort((a, b) => b.count - a.count).slice(0, props.flights);
    const peak = top[0]?.count || 1;

    return top.map((row, index) => {
        const at = anchorOf(row.value);
        const lift = Math.min(130, 30 + Math.abs(at.x - hub.x) * 0.22);

        return {
            code: row.value,
            at,
            path: `M${at.x} ${at.y}Q${(at.x + hub.x) / 2} ${Math.min(at.y, hub.y) - lift} ${hub.x} ${hub.y}`,
            delay: `${(index * 0.55).toFixed(2)}s`,
            // The busier the country, the more often it fires.
            every: `${(5.2 - 2.4 * Math.sqrt(row.count / peak)).toFixed(2)}s`,
        };
    });
});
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
            <g v-if="arcs.length" class="dm-live" aria-hidden="true">
                <g v-for="arc in arcs" :key="arc.code" :style="{ '--delay': arc.delay, '--every': arc.every }">
                    <path :d="arc.path" class="dm-trace" />
                    <path :d="arc.path" class="dm-shot" pathLength="100" />
                    <circle :cx="arc.at.x" :cy="arc.at.y" r="4" class="dm-source" />
                    <circle :cx="arc.at.x" :cy="arc.at.y" r="4" class="dm-ping" />
                </g>
                <circle :cx="hub.x" :cy="hub.y" r="7" class="dm-hub" />
                <circle :cx="hub.x" :cy="hub.y" r="7" class="dm-ping is-hub" />
                <text v-if="target" :x="hub.x" :y="hub.y + 30" text-anchor="middle" class="dm-target">{{ target }}</text>
            </g>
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
<style scoped>
.dm-live { pointer-events: none; }
.dm-trace { fill: none; stroke: var(--ui-primary); stroke-width: 1; opacity: 0.16; }
.dm-shot { fill: none; stroke: var(--ui-primary); stroke-width: 2.5; stroke-linecap: round; stroke-dasharray: 16 200; stroke-dashoffset: 16; filter: drop-shadow(0 0 3px var(--ui-primary)); animation: dm-shot var(--every) cubic-bezier(0.45, 0, 0.55, 1) var(--delay) infinite; opacity: 0; }
.dm-source { fill: var(--ui-primary); }
.dm-hub { fill: var(--ui-primary); stroke: var(--ui-bg); stroke-width: 2.5; }
.dm-ping { fill: none; stroke: var(--ui-primary); stroke-width: 1.5; transform-box: fill-box; transform-origin: center; opacity: 0; animation: dm-ping var(--every) ease-out var(--delay) infinite; }
.dm-ping.is-hub { animation-duration: 1.8s; animation-delay: 0s; }
.dm-target { fill: var(--ui-text); font-size: 17px; font-weight: 600; }
@keyframes dm-shot {
    0% { stroke-dashoffset: 16; opacity: 1; }
    55% { stroke-dashoffset: -100; opacity: 1; }
    60%, 100% { stroke-dashoffset: -100; opacity: 0; }
}
@keyframes dm-ping {
    0% { transform: scale(1); opacity: 0.8; }
    45%, 100% { transform: scale(4.5); opacity: 0; }
}
@media (prefers-reduced-motion: reduce) {
    .dm-shot, .dm-ping { animation: none; opacity: 0; }
}
</style>
