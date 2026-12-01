<script setup>
import { computed } from "vue";
import { usePage, router, Link } from "@inertiajs/vue3";
import DateRange from "./DateRange.vue";
import AsciiBackdrop from "./Home/AsciiBackdrop.vue";
import SiteCard from "./Home/SiteCard.vue";
import { currentRange } from "../period-shift.mjs";
import { figure } from "../home/metrics.mjs";
const props = defineProps(["sites", "summaries", "charts", "period", "today", "sitePeriods", "comparisons", "attention"]);
const page = usePage();
// With three sites or more, the busiest one leads the page.
const featured = computed(() => {
    if (props.sites.data.length < 3) return null;
    const pageviews = (site) => props.summaries[site.id].totals.pageviews ?? 0;
    const [first, second] = [...props.sites.data].sort((a, b) => pageviews(b) - pageviews(a));
    return pageviews(first) > pageviews(second) ? first : null;
});
const others = computed(() => props.sites.data.filter((site) => site.id !== featured.value?.id));
// Totals of the sites on screen. With several pages they would be misleading, so they are shown for a single page only.
const totals = computed(() => {
    const sum = (key) => props.sites.data.reduce((total, site) => total + (props.summaries[site.id]?.totals[key] ?? 0), 0);
    return [
        { value: props.sites.total, label: props.sites.total === 1 ? "site" : "sites" },
        ...(props.sites.data.length && props.sites.last_page === 1
            ? [
                  { value: sum("pageviews"), label: "pageviews" },
                  { value: sum("custom_events"), label: "custom events" },
              ]
            : []),
    ];
});
const card = (site) => ({
    site,
    summary: props.summaries[site.id],
    comparison: props.comparisons?.[site.id] ?? null,
    series: props.charts[site.id],
    period: props.sitePeriods[site.id],
});
const visit = (number) => {
    const range = currentRange(page.url, props.period);
    const compare = new URL(page.url, "http://perysee.local").searchParams.get("compare");
    router.get(page.props.links.dashboard, { ...range, ...(compare ? { compare } : {}), page: number });
};
</script>
<template>
    <div class="pd">
        <section class="pd-band">
            <AsciiBackdrop />
            <div class="pd-band-in">
                <div class="pd-band-head">
                    <div>
                        <p class="pd-kicker">consolidated activity · each site in its own timezone</p>
                        <h1>Home</h1>
                    </div>
                    <Link class="pd-btn pd-btn--w" :href="page.props.links['sites.create']"><span class="m" aria-hidden="true">+</span>Add site</Link>
                </div>
                <ul class="pd-totals">
                    <li v-for="total in totals" :key="total.label"><b>{{ figure(total.value) }}</b><span>{{ total.label }}</span></li>
                </ul>
            </div>
            <DateRange v-if="sites.data.length" :period="period" :today="today" comparable band />
        </section>
        <div class="pd-body">
            <div v-for="item in attention ?? []" :key="item.code" class="pd-alert" role="status">
                <span aria-hidden="true">[!]</span><b>Something needs your attention</b><span>{{ item.message }}</span>
                <Link :href="item.link">Instance health</Link>
            </div>
            <div v-if="sites.data.length" class="pd-sites">
                <template v-if="featured">
                    <div class="pd-label">
                        <span>BUSIEST SITE</span><i aria-hidden="true" /><em>{{ sitePeriods[featured.id].from }} – {{ sitePeriods[featured.id].to }} · {{ featured.timezone }}</em>
                    </div>
                    <SiteCard v-bind="card(featured)" featured />
                    <div class="pd-label"><span>YOUR SITES</span><i aria-hidden="true" /><em>{{ others.length }} more</em></div>
                </template>
                <div class="pd-grid">
                    <SiteCard v-for="site in others" :key="site.id" v-bind="card(site)" />
                </div>
            </div>
            <UEmpty
                v-else
                title="Your first insight starts with a site"
                description="Add your website and connect Lueur."
                icon="i-tabler-chart-line"
                :actions="[{ label: 'Add your first site', to: page.props.links['sites.create'] }]"
            />
            <div v-if="sites.last_page > 1" class="pd-pages">
                <UPagination :page="sites.current_page" :total="sites.total" :items-per-page="sites.per_page" @update:page="visit" />
            </div>
        </div>
    </div>
</template>
