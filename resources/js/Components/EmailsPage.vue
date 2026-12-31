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
import { Link, router } from "@inertiajs/vue3";
import EmptyState from "./EmptyState.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import PixelsPage from "./PixelsPage.vue";
import { proxiedShare } from "../emails.mjs";
const props = defineProps(["website", "period", "emailReport", "pixelPage", "siteLinks"]);
const number = new Intl.NumberFormat("en");
const day = (value) => new Intl.DateTimeFormat("en", { dateStyle: "medium", timeZone: "UTC" }).format(new Date(`${value}T00:00:00Z`));
const periods = [
    { value: "7d", label: "7 days" },
    { value: "30d", label: "30 days" },
];
const days = computed(() => props.emailReport.series.length);
const choose = (period) => router.get(props.siteLinks.emails, { period }, { preserveScroll: true, preserveState: true });
// One bar per day of the period, oldest first.
const bars = computed(() => {
    const max = Math.max(1, ...props.emailReport.series.map((point) => point.loads));
    return props.emailReport.series.map((point) => ({ ...point, height: point.loads ? Math.max(6, Math.round((point.loads / max) * 100)) : 0 }));
});
const named = computed(() => props.emailReport.campaigns.filter((row) => row.campaign !== ""));
import ReportTable from "./ui/ReportTable.vue";
const campaignColumns = [
    { accessorKey: "campaign", header: "Campaign" },
    { accessorKey: "loads", header: "Opens", num: true },
    { id: "proxied", header: "Through a proxy", num: true, class: "max-sm:hidden" },
    { accessorKey: "visits", header: "Pageviews from its links", num: true },
];
import PageHeading from "./ui/PageHeading.vue";
</script>
<template>
    <PageHeading>
        <template #title>E-mail campaigns</template>
        <template #description>
            {{ day(period.from) }} to {{ day(period.to) }}
        </template>
        <template #actions>
            <div class="flex flex-wrap items-center gap-2">
                <div class="flex gap-1" role="group" aria-label="Period">
                    <UButton
                        v-for="option in periods"
                        :key="option.value"
                        :label="option.label"
                        size="sm"
                        :color="(option.value === '30d') === (days > 7) ? 'primary' : 'neutral'"
                        :variant="(option.value === '30d') === (days > 7) ? 'soft' : 'ghost'"
                        @click="choose(option.value)"
                    />
                </div>
                <UButton v-if="siteLinks['email-links']" :to="siteLinks['email-links']" label="Build a link" icon="i-tabler-link" color="neutral" variant="outline" size="sm" />
            </div>
        </template>
    </PageHeading>

    <div class="mail-strip">
        <div>
            <small>Opens</small>
            <b>{{ number.format(emailReport.totals.loads) }}</b>
        </div>
        <div>
            <small>Through a mail proxy</small>
            <b>{{ proxiedShare(emailReport.totals) }} %</b>
        </div>
        <div>
            <small>Campaigns</small>
            <b>{{ number.format(named.length) }}</b>
        </div>
    </div>
    <section v-if="emailReport.totals.loads" class="sect" aria-label="Opens per day">
        <SectionTitle title="Opens per day" />
        <div class="email-bars" role="img" :aria-label="`Opens per day from ${day(period.from)} to ${day(period.to)}`">
            <span v-for="bar in bars" :key="bar.date" :class="{ empty: !bar.loads }" :style="{ height: bar.loads ? bar.height + '%' : '2px' }" :title="`${day(bar.date)}: ${number.format(bar.loads)}`" />
        </div>
    </section>

    <section class="sect" aria-label="By campaign">
        <SectionTitle title="By campaign" meta="?c= in the pixel, utm_campaign in the links" />
        <p v-if="!emailReport.campaigns.length" class="text-sm text-muted">No e-mail opened in this period. Put a pixel in your e-mails and tag their links with the same campaign name.</p>
        <ReportTable  v-else dense :rows="emailReport.campaigns" :columns="campaignColumns">
            <template #campaign-cell="{ row }">
                <code v-if="row.original.campaign">{{ row.original.campaign }}</code>
                <span v-else class="text-muted">Without a campaign</span>
            </template>
            <template #loads-cell="{ row }">{{ number.format(row.original.loads) }}</template>
            <template #proxied-cell="{ row }">{{ proxiedShare(row.original) }} %</template>
            <template #visits-cell="{ row }">
                <template v-if="row.original.visits === null">—</template>
                <Link v-else-if="siteLinks.campaigns && row.original.visits" :href="`${siteLinks.campaigns}?value=${encodeURIComponent(row.original.campaign)}`" class="hover:underline">{{ number.format(row.original.visits) }}</Link>
                <template v-else>{{ number.format(row.original.visits) }}</template>
            </template>
        </ReportTable>
    </section>

    <PixelsPage v-if="pixelPage" :embedded="true" screen="sites.pixels" :website="website" v-bind="pixelPage" />
</template>
<style scoped>
.email-bars {
    display: flex;
    align-items: flex-end;
    gap: 3px;
    height: 5rem;
}
.email-bars span {
    flex: 1;
    border-radius: 2px;
    background: color-mix(in srgb, var(--ui-primary) 70%, transparent);
}
.email-bars span.empty {
    background: var(--ui-border);
}
</style>
