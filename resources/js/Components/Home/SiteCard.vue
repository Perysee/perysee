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
import { queryUrl } from "../../interface-query.mjs";
import { isWaiting, siteMetrics, siteStatus } from "../../home/metrics.mjs";
import SiteMetrics from "./SiteMetrics.vue";
import SiteState from "./SiteState.vue";
import Trend from "./Trend.vue";
const props = defineProps({
    site: { type: Object, required: true },
    summary: { type: Object, required: true },
    comparison: { type: Object, default: null },
    series: { type: Array, default: () => [] },
    period: { type: Object, required: true },
    now: { type: String, required: true },
    // The colour of the square, by rank on the page.
    tone: { type: Number, default: 0 },
});
const report = computed(() => queryUrl(props.site.url, { from: props.period.from, to: props.period.to }));
const metrics = computed(() => siteMetrics(props.summary, props.comparison));
const status = computed(() => siteStatus(props.site, props.summary, props.now));
// The trend only means something for a site that is heard and has activity in this period.
const drawable = computed(
    () =>
        !isWaiting(props.site) &&
        !props.site.silent &&
        Object.values(props.summary.totals).some(Boolean),
);
</script>
<template>
    <article class="st-card">
        <header class="st-top">
            <span class="st-av" :class="`st-av-${tone % 4}`" aria-hidden="true">{{ site.name.charAt(0).toUpperCase() }}</span>
            <div class="st-id">
                <h3><Link :href="report" class="st-link">{{ site.name }}</Link></h3>
                <p>{{ site.domain }}{{ site.is_demo ? " · Demonstration data" : "" }}</p>
            </div>
            <span class="st-st" :class="`is-${status.tone}`"><i aria-hidden="true" />{{ status.label }}</span>
        </header>
        <SiteMetrics :metrics="metrics" />
        <Trend v-if="drawable" :series="series" />
        <SiteState v-else :site="site" :summary="summary" />
    </article>
</template>
