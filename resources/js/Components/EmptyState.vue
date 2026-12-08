<script setup>
import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";
// The one empty state of the workspace. On its own it is a panel; inside a card or a table (`inset`) it takes no frame
// of its own, so it never draws a box inside a box. Without `actions`, a site's report offers its tracking setup.
const props = defineProps({
    title: String,
    description: String,
    icon: { type: String, default: "i-tabler-chart-bar-off" },
    inset: Boolean,
    actions: { type: Array, default: undefined },
});
const page = usePage();
const buttons = computed(() => {
    if (props.actions) {
        return props.actions.map((action) => ({ size: "sm", ...action }));
    }
    const tracking = page.props.siteLinks?.tracking;

    return tracking ? [{ label: "Tracking setup", to: tracking, color: "neutral", variant: "outline", size: "sm" }] : [];
});
</script>
<template>
    <UEmpty
        :title="title"
        :description="description"
        :icon="icon"
        :actions="buttons"
        :variant="inset ? 'naked' : 'soft'"
        :class="inset ? 'empty-inset' : 'brand-panel empty-panel'"
    />
</template>
