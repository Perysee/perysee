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
import { router, useForm, usePage } from "@inertiajs/vue3";

// What the instance keeps and for how long: retention, the storage quota and budget, the country database.
// The forms post to the health.* routes, which send back to this page.
const props = defineProps(["health", "geolocation"]);
const page = usePage();
const retention = useForm({
    raw_retention_days: props.health.raw_retention_days,
    stats_retention_days: props.health.stats_retention_days,
});
const quota = useForm({
    storage_quota_mib:
        props.health.storage_quota_bytes === null
            ? ""
            : Math.round(props.health.storage_quota_bytes / 1048576),
});
const projection = computed(() => props.health.storage_projection);
const budgetState = computed(() => props.health.storage_budget);
const budget = useForm({
    storage_budget_mib:
        props.health.storage_budget.budget_bytes === null
            ? ""
            : Math.round(props.health.storage_budget.budget_bytes / 1048576),
    storage_mode: props.health.storage_budget.mode,
});
const modeOptions = [
    { label: "Off: alert only, nothing is deleted", value: "off" },
    { label: "Ask: wait for my agreement before each reduction", value: "ask" },
    { label: "Automatic: reduce retention by itself", value: "auto" },
];
const reduction = (caps) =>
    [
        caps.raw_days === null ? null : `raw events ${caps.raw_days} days`,
        caps.hourly_days === null ? null : `hourly aggregates ${caps.hourly_days} days`,
    ]
        .filter(Boolean)
        .join(", ");
const agree = (tier) =>
    router.put(page.props.links["health.storage.agreement"], { tier }, { preserveScroll: true });
const upload = useForm({ database: null });
const usedMebibytes = computed(() =>
    props.health.database_bytes === null ? null : (props.health.database_bytes / 1048576).toFixed(1),
);
import PageHeading from "./ui/PageHeading.vue";
</script>
<template>
    <PageHeading>
        <template #title>Data &amp; storage</template>
        <template #description>
            What the instance keeps, for how long, and how much room it may take<template v-if="usedMebibytes !== null">: {{ usedMebibytes }} MiB used today</template>.
        </template>
    </PageHeading>
    <UCard id="data-retention" class="mb-6"
        ><template #header
            ><h2 class="text-sm font-medium">Data retention</h2></template
        ><UForm
            :state="retention"
            class="space-y-5"
            @submit="
                retention.put(page.props.links['health.update'], {
                    preserveScroll: true,
                })
            "
            ><div class="form-grid">
                <UFormField
                    label="Raw events (days)"
                    name="raw_retention_days"
                    :error="retention.errors.raw_retention_days"
                    ><UInput
                        v-model="retention.raw_retention_days"
                        type="number"
                        min="1"
                        max="3650"
                        class="w-full" /></UFormField
                ><UFormField
                    label="Daily statistics (days)"
                    name="stats_retention_days"
                    :error="retention.errors.stats_retention_days"
                    ><UInput
                        v-model="retention.stats_retention_days"
                        type="number"
                        min="1"
                        max="3650"
                        class="w-full"
                /></UFormField>
            </div>
            <p class="data-note">
                Deletion is permanent. Unprocessed events are preserved. Session
                records follow the daily statistics retention. A storage budget
                can shorten these values for a while without changing them.
            </p>
            <UButton
                type="submit"
                label="Save retention"
                :loading="retention.processing" /></UForm
    ></UCard>
    <UCard class="mb-6"
        ><template #header
            ><h2 class="text-sm font-medium">Storage quota</h2></template
        ><UAlert
            v-if="projection.message"
            class="mb-5"
            :color="projection.status === 'reached' || (projection.status === 'projected' && projection.days < 30) ? 'warning' : 'neutral'"
            variant="subtle"
            :description="projection.message"
        /><UForm
            :state="quota"
            class="space-y-5"
            @submit="
                quota.put(page.props.links['health.storage'], {
                    preserveScroll: true,
                })
            "
            ><div class="form-grid">
                <UFormField
                    label="Quota (MiB)"
                    name="storage_quota_mib"
                    :error="quota.errors.storage_quota_mib"
                    ><UInput
                        v-model="quota.storage_quota_mib"
                        type="number"
                        min="1"
                        max="16777216"
                        class="w-full"
                /></UFormField>
            </div>
            <p class="data-note">
                The disk space your hosting plan gives the database. Leave empty
                for no quota. The date is estimated from the last 30 days of
                daily measurements, once 7 days are available.
            </p>
            <UButton
                type="submit"
                label="Save quota"
                :loading="quota.processing"
        /></UForm>
    </UCard>
    <UCard class="mb-6"
        ><template #header
            ><div class="flex items-center justify-between gap-3">
                <h2 class="text-sm font-medium">Storage budget</h2>
                <UBadge
                    :color="budgetState.tier > 0 ? 'warning' : 'neutral'"
                    variant="subtle"
                    >Tier {{ budgetState.tier }} · mode {{ budgetState.mode }}</UBadge
                >
            </div></template
        ><UAlert
            v-if="budgetState.tier > 0"
            class="mb-5"
            color="warning"
            variant="subtle"
            :title="`Retention is reduced (tier ${budgetState.tier})`"
            :description="`Kept at most: ${reduction(budgetState.caps)}. Your own settings are unchanged and apply again once the database is under 80% of the budget.`"
        /><UAlert
            v-if="budgetState.proposal"
            class="mb-5"
            color="warning"
            variant="subtle"
            icon="i-tabler-database-exclamation"
            :title="`The database is at ${budgetState.ratio_percent}% of its budget`"
            :description="`Nothing is deleted until you agree. Tier ${budgetState.proposal.tier} keeps at most: ${reduction(budgetState.proposal)}. Data older than that is removed by the hourly purges.`"
        >
            <template #actions
                ><UButton
                    :label="`Agree to tier ${budgetState.proposal.tier}`"
                    color="warning"
                    @click="agree(budgetState.proposal.tier)"
            /></template>
        </UAlert>
        <p v-if="budgetState.ratio_percent !== null" class="text-sm mb-5">
            Using {{ budgetState.ratio_percent }}% of the budget<span
                v-if="budgetState.checked_at"
                class="text-muted"
            >
                · measured {{ budgetState.checked_at }}</span
            >.
        </p>
        <p v-if="budget.errors.tier" class="text-sm text-error mb-5">
            {{ budget.errors.tier }}
        </p>
        <UForm
            :state="budget"
            class="space-y-5"
            @submit="
                budget.put(page.props.links['health.storage.budget'], {
                    preserveScroll: true,
                })
            "
            ><div class="form-grid">
                <UFormField
                    label="Budget (MiB)"
                    name="storage_budget_mib"
                    :error="budget.errors.storage_budget_mib"
                    ><UInput
                        v-model="budget.storage_budget_mib"
                        type="number"
                        min="1"
                        max="16777216"
                        class="w-full" /></UFormField
                ><UFormField
                    label="When the budget is reached"
                    name="storage_mode"
                    :error="budget.errors.storage_mode"
                    ><USelect
                        v-model="budget.storage_mode"
                        :items="modeOptions"
                        class="w-full"
                /></UFormField>
            </div>
            <p class="data-note">
                A size you want to stay under, checked every hour. At 100% the
                retention is reduced one tier at a time, at most once a day:
                raw events 30 days, then 7 days, then hourly aggregates 90 days,
                then 30 days. Your retention settings are never rewritten and a
                tier can only shorten them. Everything returns to normal under
                80%. Daily statistics are never touched. Reduced data is
                deleted for good: take a backup first. Choosing Automatic is
                recorded in the access log.
            </p>
            <UButton
                type="submit"
                label="Save budget"
                :loading="budget.processing"
        /></UForm>
    </UCard>
    <UCard
        ><template #header
            ><h2 class="text-sm font-medium">
                Local country database
            </h2></template
        ><UBadge
            :color="geolocation.available ? 'success' : 'warning'"
            variant="subtle"
            >{{
                geolocation.available
                    ? "Available · built " + geolocation.built_at
                    : "Unavailable · collection continues without countries"
            }}</UBadge
        ><UForm
            :state="upload"
            class="flex flex-wrap gap-4 items-end my-5"
            @submit="
                upload.post(page.props.links['health.geolocation'], {
                    forceFormData: true,
                    preserveScroll: true,
                })
            "
            ><UFormField
                label="DB-IP Country MMDB · 20 MiB maximum"
                name="database"
                :error="upload.errors.database"
                ><UInput
                    type="file"
                    accept=".mmdb"
                    @change="
                        upload.database = $event.target.files[0]
                    " /></UFormField
            ><UButton
                type="submit"
                label="Import database"
                color="neutral"
                variant="outline"
                :loading="upload.processing"
                :disabled="!upload.database"
        /></UForm>
        <p class="data-note">
            <a href="https://db-ip.com" class="underline" rel="noreferrer"
                >IP Geolocation by DB-IP</a
            >
            · Approximate country data. Raw IP addresses are not stored.
            Imported databases override the bundled edition.
        </p></UCard
    >
</template>
