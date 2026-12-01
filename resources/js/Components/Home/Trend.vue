<script setup>
import { computed } from "vue";
import { alignByRank } from "../../comparison.mjs";
import { areaPath, linePath } from "../../home/chart.mjs";
const props = defineProps({
    series: { type: Array, required: true },
    previous: { type: Array, default: null },
});
const paths = computed(() => {
    const current = props.series.map((point) => point.pageviews ?? null);
    const byRank = alignByRank(props.previous);
    const before = props.previous?.length ? props.series.map((_, index) => byRank.get(index)?.pageviews ?? null) : [];
    const max = Math.max(1, ...current, ...before) * 1.12;
    return {
        area: areaPath(current, 300, 92, max),
        line: linePath(current, 300, 92, max),
        previous: linePath(before, 300, 92, max),
    };
});
</script>
<template>
    <div class="pd-trend">
        <svg viewBox="0 0 300 92" preserveAspectRatio="none" role="img" aria-label="Pageviews trend">
            <path :d="paths.area" fill="var(--num)" fill-opacity="0.09" />
            <path :d="paths.previous" fill="none" stroke="var(--dim)" stroke-opacity="0.6" stroke-width="1" stroke-dasharray="3 4" vector-effect="non-scaling-stroke" />
            <path :d="paths.line" fill="none" stroke="var(--num)" stroke-width="1.5" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
        </svg>
    </div>
</template>
