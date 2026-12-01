<script setup>
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import { isWaiting } from "../../home/metrics.mjs";
const props = defineProps({
    site: { type: Object, required: true },
    summary: { type: Object, required: true },
});
// What replaces the trend when there is nothing to draw, and what to do about it.
const state = computed(() => {
    if (isWaiting(props.site))
        return {
            figure: "[..] listening for the first event",
            title: "Waiting for the first event",
            text: "Add the Lueur script to your website to start measuring.",
            action: "Set up tracking",
            url: props.site.tracking_url,
            button: "pd-btn--b",
        };
    if (props.site.silent)
        return {
            tone: "is-warn",
            figure: "[!!] no event for several days",
            title: "Silent: no event for several days",
            text: "Check that the script is still on your pages.",
            action: "Verify the installation",
            url: props.site.verify_url,
            button: "pd-btn--l",
        };
    return null;
});
</script>
<template>
    <div v-if="state" class="pd-state" :class="state.tone">
        <pre aria-hidden="true">{{ state.figure }}<span>_</span></pre>
        <h4>{{ state.title }}</h4>
        <p>{{ state.text }}</p>
        <Link class="pd-btn pd-btn--s" :class="state.button" :href="state.url">{{ state.action }}</Link>
    </div>
    <div v-else class="pd-state">
        <p>No traffic in this period</p>
    </div>
</template>
