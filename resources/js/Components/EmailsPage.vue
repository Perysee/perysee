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
</script>
<template>
    <div class="page-heading">
        <div>
            <h1>E-mail campaigns</h1>
            <p class="text-sm text-muted">The opens of your e-mails, counted by their pixels, and the visits their links bring, campaign by campaign.</p>
        </div>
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
    </div>

    <UCard class="mb-5">
        <div class="flex flex-wrap items-end gap-x-10 gap-y-4">
            <div>
                <p class="text-xs text-muted">Opens</p>
                <p class="text-2xl font-semibold tabular-nums">{{ number.format(emailReport.totals.loads) }}</p>
            </div>
            <div>
                <p class="text-xs text-muted">Through a mail proxy</p>
                <p class="text-2xl font-semibold tabular-nums">{{ proxiedShare(emailReport.totals) }} %</p>
            </div>
            <div>
                <p class="text-xs text-muted">Campaigns</p>
                <p class="text-2xl font-semibold tabular-nums">{{ number.format(named.length) }}</p>
            </div>
            <div class="email-bars" role="img" :aria-label="`Opens per day from ${day(period.from)} to ${day(period.to)}`">
                <span v-for="bar in bars" :key="bar.date" :class="{ empty: !bar.loads }" :style="{ height: bar.loads ? bar.height + '%' : '2px' }" :title="`${day(bar.date)}: ${number.format(bar.loads)}`" />
            </div>
        </div>
        <p class="mt-3 text-xs text-muted">From {{ day(period.from) }} to {{ day(period.to) }}. Opens are loads, not readers: an e-mail opened twice counts twice, and some mail apps load the images before anyone reads them.</p>
    </UCard>

    <UCard>
        <template #header><h2 class="text-sm font-medium">By campaign</h2></template>
        <EmptyState
            v-if="!emailReport.campaigns.length"
            inset
            icon="i-tabler-mail"
            title="No e-mail opened in this period"
            description="Put an e-mail pixel in your e-mails, with the name of the campaign, and tag their links with the same name."
            :actions="siteLinks['email-links'] ? [{ label: 'Build campaign links', to: siteLinks['email-links'], color: 'neutral', variant: 'outline' }] : []"
        />
        <table v-else class="w-full text-sm">
            <thead>
                <tr class="text-left text-xs text-muted">
                    <th class="py-2 pr-3 font-medium">Campaign</th>
                    <th class="py-2 pr-3 text-right font-medium">Opens</th>
                    <th class="hidden py-2 pr-3 text-right font-medium sm:table-cell">Through a proxy</th>
                    <th class="py-2 text-right font-medium">Pageviews from its links</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-default">
                <tr v-for="row in emailReport.campaigns" :key="row.campaign">
                    <td class="py-2.5 pr-3">
                        <code v-if="row.campaign">{{ row.campaign }}</code>
                        <span v-else class="text-muted">Without a campaign</span>
                    </td>
                    <td class="py-2.5 pr-3 text-right tabular-nums">{{ number.format(row.loads) }}</td>
                    <td class="hidden py-2.5 pr-3 text-right tabular-nums sm:table-cell">{{ proxiedShare(row) }} %</td>
                    <td class="py-2.5 text-right tabular-nums">
                        <template v-if="row.visits === null">—</template>
                        <Link v-else-if="siteLinks.campaigns && row.visits" :href="`${siteLinks.campaigns}?value=${encodeURIComponent(row.campaign)}`" class="hover:underline">{{ number.format(row.visits) }}</Link>
                        <template v-else>{{ number.format(row.visits) }}</template>
                    </td>
                </tr>
            </tbody>
        </table>
        <p v-if="emailReport.campaigns.length" class="mt-4 text-xs text-muted">
            A campaign is matched by its name: <code>?c=</code> in the address of the pixel, <code>utm_campaign</code> in its links.
        </p>
    </UCard>

    <PixelsPage v-if="pixelPage" :embedded="true" screen="sites.pixels" :website="website" v-bind="pixelPage" />
</template>
<style scoped>
.email-bars {
    display: flex;
    align-items: flex-end;
    gap: 2px;
    height: 3rem;
    flex: 1 1 14rem;
    max-width: 28rem;
}
.email-bars span {
    flex: 1;
    border-radius: 1px;
    background: color-mix(in srgb, var(--ui-primary) 70%, transparent);
}
.email-bars span.empty {
    background: var(--ui-border);
}
</style>
