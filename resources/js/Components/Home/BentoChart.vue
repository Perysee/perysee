<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, ref } from "vue";
import { alignByRank, previousLabel } from "../../comparison.mjs";
import { shortDate } from "../../chart-options.mjs";
import { notePlaces, smoothArea, smoothLine } from "../../home/chart.mjs";
import { figure } from "../../home/metrics.mjs";
const props = defineProps({
    series: { type: Array, required: true },
    previous: { type: Array, default: null },
    metric: { type: String, default: "pageviews" },
    name: { type: String, default: "Pageviews" },
    // Note markers from moduleChartMarkers() (continuity.mjs), such as annotations.
    notes: { type: Array, default: () => [] },
});
const places = computed(() => notePlaces(props.series, props.notes));
const values = computed(() => props.series.map((point) => point[props.metric] ?? null));
const aligned = computed(() => {
    const byRank = alignByRank(props.previous);
    return props.series.map((_, index) => byRank.get(index) ?? null);
});
const before = computed(() => (props.previous?.length ? aligned.value.map((point) => point?.[props.metric] ?? null) : []));
// A little headroom above the highest point, so the line never touches the title.
const max = computed(() => Math.max(1, ...values.value, ...before.value) * 1.12);
const paths = computed(() => ({
    area: smoothArea(values.value, 1000, 300, max.value),
    line: smoothLine(values.value, 1000, 300, max.value),
    before: smoothLine(before.value, 1000, 300, max.value),
}));
const last = computed(() => values.value.findLast((value) => value !== null));
const dotTop = computed(() => (last.value === undefined ? null : `${((1 - last.value / max.value) * 100).toFixed(2)}%`));
// Six date labels, evenly spread from the first point to the last.
const labels = computed(() => {
    const count = props.series.length;
    if (!count) return [];
    const indexes = [...new Set(Array.from({ length: Math.min(6, count) }, (_, slot) => Math.round((slot * (count - 1)) / Math.max(1, Math.min(6, count) - 1))))];
    return indexes.map((index) => {
        const label = props.series[index].label;
        return { at: index, label: /^\d{2}:\d{2}/.test(label) ? label.slice(0, 5) : shortDate(label) };
    });
});
const hover = ref(-1);
const move = (event) => {
    const box = event.currentTarget.getBoundingClientRect();
    const end = props.series.length - 1;
    hover.value = Math.max(0, Math.min(end, Math.round(((event.clientX - box.left) / box.width) * end)));
};
const step = (direction) => {
    const end = props.series.length - 1;
    hover.value = Math.max(0, Math.min(end, hover.value < 0 ? end : hover.value + direction));
};
const tip = computed(() => {
    const point = props.series[hover.value];
    if (!point) return null;
    const at = props.series.length === 1 ? 0.5 : hover.value / (props.series.length - 1);
    return {
        at: `${(at * 100).toFixed(2)}%`,
        label: point.label,
        value: figure(point[props.metric]),
        side: at > 0.62 ? { right: `calc(${((1 - at) * 100).toFixed(2)}% + 12px)` } : { left: `calc(${(at * 100).toFixed(2)}% + 12px)` },
        previous: aligned.value[hover.value],
        note: places.value.find((place) => place.index === hover.value)?.description,
    };
});
</script>
<template>
    <div
        class="sh-chart"
        tabindex="0"
        role="group"
        :aria-label="`${name} over the period.${places.length ? ` Dashed lines mark notes: ${places.map((place) => place.description).join('; ')}.` : ''} Use the arrow keys to read each point.`"
        @mousemove="move"
        @mouseleave="hover = -1"
        @keydown.left.prevent="step(-1)"
        @keydown.right.prevent="step(1)"
        @blur="hover = -1"
    >
        <svg class="sh-draw" viewBox="0 0 1000 300" preserveAspectRatio="none" aria-hidden="true">
            <defs>
                <linearGradient id="sh-fill" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="var(--ui-primary)" stop-opacity="0.28" />
                    <stop offset="1" stop-color="var(--ui-primary)" stop-opacity="0" />
                </linearGradient>
            </defs>
            <path v-if="before.length" :d="paths.before" fill="none" stroke="var(--sh-line)" stroke-width="1.5" vector-effect="non-scaling-stroke" />
            <path :d="paths.area" fill="url(#sh-fill)" />
            <path :d="paths.line" fill="none" stroke="var(--ui-primary)" stroke-width="2.5" stroke-linecap="round" vector-effect="non-scaling-stroke" />
        </svg>
        <div v-for="place in places" :key="place.index" class="sh-note" :style="{ left: place.left }" aria-hidden="true">
            <span>{{ place.text }}</span>
        </div>
        <i v-if="dotTop && hover < 0" class="sh-dot" :style="{ top: dotTop }" />
        <template v-if="tip">
            <div class="sh-cross" :style="{ left: tip.at }" />
            <div class="sh-tip" :style="tip.side" role="status">
                <span>{{ tip.label }}</span>
                <b>{{ tip.value }}</b>
                <span v-if="tip.note">{{ tip.note }}</span>
                <span v-if="before.length && tip.previous">previous ({{ previousLabel(tip.previous) }}) {{ figure(tip.previous[metric]) }}</span>
            </div>
        </template>
        <div class="sh-x" aria-hidden="true">
            <span v-for="tick in labels" :key="tick.at">{{ tick.label }}</span>
        </div>
    </div>
</template>
