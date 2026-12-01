<script setup>
import { computed } from "vue";
import { Link } from "@inertiajs/vue3";
import { queryUrl } from "../../interface-query.mjs";
import { isWaiting, siteMetrics, siteStatus } from "../../home/metrics.mjs";
import ActivityChart from "./ActivityChart.vue";
import SiteMetrics from "./SiteMetrics.vue";
import SiteState from "./SiteState.vue";
import Trend from "./Trend.vue";
const props = defineProps({
    site: { type: Object, required: true },
    summary: { type: Object, required: true },
    comparison: { type: Object, default: null },
    series: { type: Array, default: () => [] },
    period: { type: Object, required: true },
    featured: Boolean,
});
const report = computed(() => queryUrl(props.site.url, { from: props.period.from, to: props.period.to }));
const metrics = computed(() => siteMetrics(props.summary, props.comparison));
const status = computed(() => siteStatus(props.site, props.summary));
// The trend only means something for a site that is heard and has activity in this period.
const drawable = computed(
    () =>
        !isWaiting(props.site) &&
        !props.site.silent &&
        Object.values(props.summary.totals).some(Boolean),
);
</script>
<template>
    <article class="pd-card">
        <header class="pd-card-head">
            <div class="pd-site">
                <span class="pd-av pd-av--lg" :class="{ 'pd-av--b': featured }" aria-hidden="true">{{ site.name.charAt(0).toUpperCase() }}</span>
                <div>
                    <h3><Link :href="report">{{ site.name }}</Link></h3>
                    <p>{{ site.domain }}{{ site.is_demo ? " · Demonstration data" : "" }}</p>
                </div>
            </div>
            <div class="pd-card-side">
                <span class="pd-status" :class="status.tone">{{ status.label }}</span>
                <Link v-if="featured" class="pd-btn pd-btn--s pd-btn--l" :href="report">Open report <UIcon name="i-tabler-arrow-up-right" class="pd-icon" aria-hidden="true" /></Link>
            </div>
        </header>
        <div v-if="featured" class="pd-feat-body">
            <SiteMetrics :metrics="metrics" />
            <ActivityChart v-if="drawable" :series="series" :previous="comparison?.series" />
            <SiteState v-else :site="site" :summary="summary" />
        </div>
        <template v-else>
            <SiteMetrics :metrics="metrics" />
            <Trend v-if="drawable" :series="series" :previous="comparison?.series" />
            <SiteState v-else :site="site" :summary="summary" />
            <footer class="pd-foot">
                <span>{{ period.from }} – {{ period.to }} · {{ site.timezone }}</span>
                <Link :href="report">Open report <UIcon name="i-tabler-arrow-up-right" class="pd-icon" aria-hidden="true" /></Link>
            </footer>
        </template>
    </article>
</template>
