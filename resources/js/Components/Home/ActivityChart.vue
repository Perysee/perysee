<script setup>
import { computed, ref } from "vue";
import { alignByRank, previousLabel } from "../../comparison.mjs";
import { areaPath, linePath, niceScale, xTicks } from "../../home/chart.mjs";
import { figure } from "../../home/metrics.mjs";
const props = defineProps({
    series: { type: Array, required: true },
    previous: { type: Array, default: null },
});
const compared = computed(() => !!props.previous?.length);
const values = computed(() => props.series.map((point) => point.pageviews ?? null));
const aligned = computed(() => {
    const byRank = alignByRank(props.previous);
    return props.series.map((_, index) => byRank.get(index) ?? null);
});
const before = computed(() => (compared.value ? aligned.value.map((point) => point?.pageviews ?? null) : []));
const scale = computed(() => niceScale(Math.max(0, ...values.value, ...before.value)));
const hourly = computed(() => /^\d{2}:\d{2}/.test(props.series[0]?.label ?? ""));
const ticks = computed(() => xTicks(props.series.map((point) => point.label)));
const percent = (value) => `${(value * 100).toFixed(2)}%`;
const hover = ref(-1);
const move = (event) => {
    const box = event.currentTarget.getBoundingClientRect();
    const last = props.series.length - 1;
    hover.value = Math.max(0, Math.min(last, Math.round(((event.clientX - box.left) / box.width) * last)));
};
const step = (direction) => {
    const last = props.series.length - 1;
    hover.value = Math.max(0, Math.min(last, hover.value < 0 ? last : hover.value + direction));
};
const tip = computed(() => {
    const point = props.series[hover.value];
    if (!point) return null;
    const at = props.series.length === 1 ? 0.5 : hover.value / (props.series.length - 1);
    return {
        at,
        label: point.label,
        value: figure(point.pageviews),
        dot: point.pageviews === null ? null : percent(1 - point.pageviews / scale.value.max),
        side: at > 0.62 ? { right: `calc(${percent(1 - at)} + 12px)` } : { left: `calc(${percent(at)} + 12px)` },
        previous: aligned.value[hover.value],
    };
});
</script>
<template>
    <div class="pd-chart">
        <div class="pd-chart-head">
            <h4>Activity over time</h4>
            <p>
                <span>pageviews · {{ hourly ? "hourly" : "daily" }}</span
                ><span v-if="compared">previous period</span>
            </p>
        </div>
        <div
            class="pd-plot"
            tabindex="0"
            role="group"
            aria-label="Pageviews over the selected period. Use the arrow keys to read each point."
            @mousemove="move"
            @mouseleave="hover = -1"
            @keydown.left.prevent="step(-1)"
            @keydown.right.prevent="step(1)"
            @blur="hover = -1"
        >
            <div v-for="(tick, index) in scale.ticks" :key="tick" class="pd-y" :style="{ bottom: `${index * 25}%` }">
                <span>{{ figure(tick) }}</span>
            </div>
            <svg viewBox="0 0 1000 240" preserveAspectRatio="none" aria-hidden="true">
                <path :d="areaPath(values, 1000, 240, scale.max)" fill="var(--num)" fill-opacity="0.09" />
                <path :d="linePath(before, 1000, 240, scale.max)" fill="none" stroke="var(--dim)" stroke-width="1" stroke-dasharray="4 4" vector-effect="non-scaling-stroke" />
                <path :d="linePath(values, 1000, 240, scale.max)" fill="none" stroke="var(--num)" stroke-width="2" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
            </svg>
            <template v-if="tip">
                <div class="pd-cross" :style="{ left: percent(tip.at) }"><i v-if="tip.dot" :style="{ top: tip.dot }" /></div>
                <div class="pd-tip" :style="tip.side" role="status">
                    <b>{{ tip.label }}</b>
                    <span>Pageviews <strong>{{ tip.value }}</strong></span>
                    <span v-if="compared && tip.previous">Previous ({{ previousLabel(tip.previous) }}) <strong>{{ figure(tip.previous.pageviews) }}</strong></span>
                </div>
            </template>
        </div>
        <div class="pd-x" aria-hidden="true">
            <span v-for="tick in ticks" :key="tick.at" :style="{ left: percent(tick.at) }">{{ tick.label }}</span>
        </div>
    </div>
</template>
