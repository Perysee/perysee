<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from "vue";
import { useChartTheme, prefersReducedMotion } from "../../charts/theme.mjs";
import { dayLabel, stepOption } from "../../charts/step-option.mjs";

// The step chart of a report. ECharts draws the axes, the area and the two staircases; the crosshair and the
// tooltip are page elements, so they read like the rest of the interface and can be reached without a mouse.
const props = defineProps({
    dates: { type: Array, required: true },
    values: { type: Array, required: true },
    previous: { type: Array, default: null },
    unit: { type: String, default: "views" },
    singular: { type: String, default: "view" },
    label: { type: String, required: true },
    height: { type: Number, default: 263 },
    previousLabel: { type: String, default: "Previous" },
    currentLabel: { type: String, default: "This period" },
});
const el = ref(null);
const chart = shallowRef(null);
const theme = useChartTheme();
const hover = ref(null);
const box = ref({ left: 0, right: 0, top: 0, bottom: 0, width: 0 });
const labels = computed(() => props.dates.map(dayLabel));
const peak = computed(() => {
    let best = -1;
    props.values.forEach((value, index) => {
        if (value !== null && value !== undefined && (best < 0 || value > props.values[best])) best = index;
    });
    return best;
});
// At rest the tooltip rests on the busiest day; moving the pointer over the chart moves it.
const day = computed(() => (hover.value !== null ? hover.value : peak.value));
const focused = computed(() => hover.value !== null);
const fmt = (value) => (value === null || value === undefined ? "—" : value.toLocaleString("en-US"));
const unitOf = (value) => `${fmt(value)} ${value === 1 ? props.singular : props.unit}`;
const pixel = (index, value) => {
    if (!chart.value || index < 0) return null;
    const point = chart.value.convertToPixel({ xAxisIndex: 0, yAxisIndex: 0 }, [index + 0.5, value ?? 0]);

    return point && Number.isFinite(point[0]) ? { x: point[0], y: point[1] } : null;
};
const spot = computed(() => (day.value >= 0 && props.values[day.value] !== null ? pixel(day.value, props.values[day.value]) : null));
const before = computed(() => (props.previous && day.value >= 0 && props.previous[day.value] != null ? pixel(day.value, props.previous[day.value]) : null));
const baseline = computed(() => chart.value?.convertToPixel({ yAxisIndex: 0 }, 0) ?? 0);
const tip = computed(() => {
    if (!spot.value) return null;
    const flip = spot.value.x > box.value.width * 0.62;

    const top = `${Math.max(8, Math.min(spot.value.y - 2, props.height - 150))}px`;

    return flip ? { right: `${box.value.width - spot.value.x + 10}px`, top } : { left: `${spot.value.x + 10}px`, top };
});
const gap = computed(() => (props.previous && props.previous[day.value] != null ? props.values[day.value] - props.previous[day.value] : null));

async function draw() {
    if (!el.value) return;
    const echarts = await import("../../vue-charts.js");
    if (!chart.value) {
        chart.value = echarts.create(el.value);
        chart.value.getZr().on("mousemove", (event) => {
            const index = Math.floor(chart.value.convertFromPixel({ xAxisIndex: 0 }, event.offsetX));
            hover.value = index >= 0 && index < props.dates.length && props.values[index] !== null ? index : null;
        });
        chart.value.getZr().on("globalout", () => (hover.value = null));
    }
    const option = stepOption({ values: props.values, previous: props.previous, labels: labels.value, theme: theme.value, reduced: prefersReducedMotion() });
    delete option._scale;
    chart.value.setOption(option, { notMerge: true });
    chart.value.resize();
    const width = chart.value.getWidth();
    box.value = { width, left: 0, right: 48, top: 8, bottom: 30 };
    // The overlay needs the pixels of the finished layout.
    hover.value = hover.value;
}
let observer;
onMounted(() => {
    draw();
    observer = new ResizeObserver(() => chart.value && draw());
    observer.observe(el.value);
});
onBeforeUnmount(() => {
    observer?.disconnect();
    chart.value?.dispose();
});
watch(() => [props.values, props.previous, props.dates, theme.value], draw);
const key = (event) => {
    const last = props.dates.length - 1;
    const from = hover.value ?? peak.value;
    if (event.key === "ArrowLeft") hover.value = Math.max(0, from - 1);
    else if (event.key === "ArrowRight") hover.value = Math.min(last, from + 1);
    else if (event.key === "Home") hover.value = 0;
    else if (event.key === "End") hover.value = last;
    else if (event.key === "Escape") hover.value = null;
    else return;
    event.preventDefault();
};
</script>
<template>
    <figure class="stepchart" :style="{ height: `${height}px` }">
        <div
            ref="el"
            class="stepchart-canvas"
            tabindex="0"
            role="img"
            :aria-label="`${label}. Use the left and right arrow keys to read each day.`"
            @keydown="key"
            @blur="hover = null"
        />
        <template v-if="spot">
            <span class="sc-line" :style="{ left: `${spot.x}px`, top: `${spot.y}px`, height: `${baseline - spot.y}px` }" aria-hidden="true" />
            <span v-if="before" class="sc-dot is-ghost" :style="{ left: `${before.x}px`, top: `${before.y}px` }" aria-hidden="true" />
            <span class="sc-dot" :style="{ left: `${spot.x}px`, top: `${spot.y}px` }" aria-hidden="true" />
            <div class="sc-tip" :class="{ 'is-wide': focused && previous }" :style="tip" role="status" aria-live="polite">
                <small>{{ labels[day] }}</small>
                <template v-if="focused && previous">
                    <p><i /><span>{{ currentLabel }}</span><b>{{ fmt(values[day]) }}</b></p>
                    <p><i class="is-ghost" /><span>{{ previousLabel }}</span><b>{{ fmt(previous[day]) }}</b></p>
                    <em v-if="gap !== null">{{ gap > 0 ? "+" : gap < 0 ? "-" : "" }}{{ fmt(Math.abs(gap)) }} vs the same day before</em>
                </template>
                <strong v-else>{{ unitOf(values[day]) }}</strong>
            </div>
        </template>
        <figcaption class="sr-only">{{ label }}</figcaption>
    </figure>
</template>
