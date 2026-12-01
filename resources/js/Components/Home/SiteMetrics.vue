<script setup>
defineProps({ metrics: { type: Array, required: true } });
</script>
<template>
    <div class="pd-metrics">
        <div v-for="metric in metrics" :key="metric.key" class="pd-metric">
            <span>{{ metric.label }}</span><b>{{ metric.value }}</b>
            <p v-if="metric.variation?.percent" class="pd-var">
                <span :class="`pd-delta is-${metric.variation.direction}`">{{ metric.variation.percent }}</span
                ><small>vs previous</small><span class="sr-only">{{ metric.variation.label }}</span>
            </p>
            <span v-else-if="metric.variation?.reasonText" class="pd-note is-long"
                >Previous: {{ metric.variation.previousText }}. {{ metric.variation.reasonText }}</span
            >
            <span v-else-if="metric.unavailable" class="pd-note">Unavailable</span>
        </div>
    </div>
</template>
