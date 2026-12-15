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
import { Link } from "@inertiajs/vue3";
import { isWaiting } from "../../home/metrics.mjs";
const props = defineProps({
    site: { type: Object, required: true },
    summary: { type: Object, required: true },
});
// What replaces the trend when there is nothing to draw, and what to do about it. A client has no tracking setup
// to open: the state then says who acts instead of offering a button that leads nowhere.
const state = computed(() => {
    if (isWaiting(props.site))
        return props.site.tracking_url ? {
            figure: "[..] listening for the first event",
            title: "Waiting for the first event",
            text: "Add the Lueur script to your website to start measuring.",
            action: "Set up tracking",
            url: props.site.tracking_url,
            button: "pd-btn--b",
        } : {
            figure: "[..] listening for the first event",
            title: "Waiting for the first event",
            text: "The measurement of this site has not started yet. Its owner adds the script to the pages.",
        };
    if (props.site.silent)
        return props.site.verify_url ? {
            tone: "is-warn",
            figure: "[!!] no event for several days",
            title: "Silent: no event for several days",
            text: "Check that the script is still on your pages.",
            action: "Installation check",
            url: props.site.verify_url,
            button: "pd-btn--l",
        } : {
            tone: "is-warn",
            figure: "[!!] no event for several days",
            title: "Silent: no event for several days",
            text: "The figures stop at the last event received. Its owners see the same warning on their side.",
        };
    return null;
});
</script>
<template>
    <div v-if="state" class="pd-state" :class="state.tone">
        <pre aria-hidden="true">{{ state.figure }}<span>_</span></pre>
        <h4>{{ state.title }}</h4>
        <p>{{ state.text }}</p>
        <Link v-if="state.url" class="pd-btn pd-btn--s" :class="state.button" :href="state.url">{{ state.action }}</Link>
    </div>
    <div v-else class="pd-state">
        <p>No traffic in this period</p>
    </div>
</template>
