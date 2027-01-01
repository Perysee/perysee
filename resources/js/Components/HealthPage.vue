<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import EmptyState from "./EmptyState.vue";
import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";

// What the instance is doing: collection, consolidation, e-mail, storage and modules. The settings are under
// Settings (Data & storage, Mail, Updates); each warning here says where to act.
const props = defineProps(["health", "hosting", "cron", "moduleCards", "moduleFailures", "undeclaredProxy"]);
// The limits of the hosting plan, with what to change when one gets in the way.
const hostingStates = { good: { color: "success", label: "Good" }, watch: { color: "warning", label: "Watch" }, fix: { color: "error", label: "Fix" } };
const hostingRows = computed(() => props.hosting ?? []);
const hostingSummary = computed(() => {
    const fix = hostingRows.value.filter((row) => row.state === "fix").length;
    const watch = hostingRows.value.filter((row) => row.state === "watch").length;
    return fix ? { color: "error", label: `${fix} to fix` } : watch ? { color: "warning", label: `${watch} to watch` } : { color: "success", label: "All good" };
});
const page = usePage();
const mailQueue = computed(() => props.health.mail_queue);
const mailStopped = {
    authentication: "The mail server refused the login. Fix the user name or password in the mail settings: the queue resumes once they are saved.",
    sender_rejected: "The mail server refused the sender address. Use an address your hosting plan allows in the mail settings: the queue resumes once they are saved.",
};
const budgetState = computed(() => props.health.storage_budget);
const projection = computed(() => props.health.storage_projection);
const storageWarning = computed(() => {
    if (budgetState.value.proposal) {
        return { title: `The database is at ${budgetState.value.ratio_percent}% of its budget`, description: "A reduction of the retention waits for your agreement." };
    }
    if (budgetState.value.tier > 0) {
        return { title: `Retention is reduced (tier ${budgetState.value.tier})`, description: "The storage budget shortens the retention until the database is back under 80% of it." };
    }
    if (projection.value.status === "reached" || (projection.value.status === "projected" && projection.value.days < 30)) {
        return { title: "The storage quota is close", description: projection.value.message };
    }
    return null;
});
const cronLate = computed(
    () =>
        !props.health.heartbeat ||
        Date.now() - new Date(props.health.heartbeat).getTime() > 600000,
);
const backlogLate = computed(
    () =>
        props.health.oldest_pending &&
        Date.now() - new Date(props.health.oldest_pending + "Z").getTime() >
            900000,
);
const mebibytes = (bytes) => (bytes / 1048576).toFixed(1);
const largestTables = computed(() =>
    props.health.largest_tables.map((table) => ({
        name: table.name,
        size: mebibytes(table.data_bytes + table.index_bytes),
        rows: table.row_estimate === null ? "—" : table.row_estimate.toLocaleString(),
    })),
);
const processing = computed(() =>
    Object.entries({
        heartbeat: "Last scheduler heartbeat",
        aggregate_success: "Last successful consolidation",
        oldest_pending: "Oldest pending event",
        collection_failures: "Collection failures",
        collection_rejections: "Collection rejections",
        property_truncations: "Event properties shortened",
        deleting_sites: "Sites being deleted",
    }).map(([key, label]) => ({
        label,
        value: props.health[key] ?? "Unavailable",
    })),
);
import PageHeading from "./ui/PageHeading.vue";
</script>
<template>
    <PageHeading>
        <template #title>Health</template>
        <template #description>
            Collection, consolidation, e-mail, storage and modules.
        </template>
        <template #actions>
            <div class="flex flex-wrap items-center gap-3">
                <UBadge
                    :color="cronLate || backlogLate ? 'warning' : 'success'"
                    variant="subtle"
                    >{{
                        cronLate
                            ? "Check your scheduler"
                            : backlogLate
                              ? "Consolidation delayed"
                              : "Scheduler active"
                    }}</UBadge
                >
            </div>
        </template>
    </PageHeading>
    <UAlert
        v-if="cronLate"
        class="mb-5"
        color="warning"
        variant="subtle"
        icon="i-tabler-clock"
        title="Scheduler heartbeat missing or late"
        description="The scheduler has not reported in. Add the cron job shown under “Scheduled task” in your hosting panel, then allow up to five minutes: the heartbeat is recorded every five minutes. Unprocessed events are preserved."
    /><UAlert
        v-if="undeclaredProxy"
        class="mb-5"
        color="warning"
        variant="subtle"
        icon="i-tabler-route"
        title="Reverse proxy not declared"
        :description="`All visitors reach Perysee from ${undeclaredProxy}: they share one collection limit and have no country. Set PERYSEE_TRUSTED_PROXIES=${undeclaredProxy} in the .env file, then restart Perysee.`"
    /><UAlert
        v-if="health.aggregate_error"
        color="error"
        variant="subtle"
        title="Last aggregation error"
        :description="
            health.aggregate_error.type + ' · ' + health.aggregate_error.at
        "
        class="mb-5"
    />
    <UAlert
        v-if="health.quarantined_events"
        class="mb-5"
        color="warning"
        variant="subtle"
        icon="i-tabler-alert-triangle"
        :title="`${health.quarantined_events} ${health.quarantined_events === 1 ? 'event' : 'events'} set aside`"
        description="These could not be consolidated and are not counted in the reports. They are kept and tried again after the next update. The reason is in storage/logs."
    />
    <UAlert
        v-if="storageWarning"
        class="mb-5"
        color="warning"
        variant="subtle"
        icon="i-tabler-database-exclamation"
        :title="storageWarning.title"
        :description="storageWarning.description"
        :actions="[{ label: 'Open Data & storage', to: page.props.links['settings.data'], color: 'warning', variant: 'outline', size: 'sm' }]"
    />
    <UAlert color="neutral" variant="subtle" class="mb-5" title="Session-flow calculations" :description="`${health.journey_reports_pending} pending, ${health.journey_reports_errors} failed`" />
    <UAlert v-if="health.segments_rebuild" color="neutral" variant="subtle" class="mb-5" title="Cross-filter reconstruction" :description="`${health.segments_rebuild.pending} events pending · last run ${health.segments_rebuild.at}`" />
    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-5 mb-6">
        <UCard
            v-for="item in [
                {
                    label: 'Pending events',
                    value: health.backlog,
                    unit: 'waiting for consolidation',
                },
                {
                    label: 'Estimated storage',
                    value:
                        health.database_bytes === null
                            ? '—'
                            : mebibytes(health.database_bytes),
                    unit: 'MiB · database and indexes',
                },
                {
                    label: 'Raw retention',
                    value: health.raw_retention_days,
                    unit: 'days · processed events only',
                },
                {
                    label: 'Statistics retention',
                    value: health.stats_retention_days,
                    unit: 'days · consolidated reports',
                },
            ]"
            :key="item.label"
            ><span class="metric-label">{{ item.label }}</span
            ><strong class="metric-value">{{ item.value }}</strong>
            <p class="text-[11px] text-muted mt-2">{{ item.unit }}</p></UCard
        >
    </div>
    <UCard v-if="largestTables.length" class="mb-6" :ui="{ body: 'p-0 sm:p-0' }"
        ><template #header
            ><h2 class="text-sm font-medium">Largest tables</h2></template
        ><UTable class="wide-table"
            :data="largestTables"
            :columns="[
                { accessorKey: 'name', header: 'Table' },
                { accessorKey: 'size', header: 'MiB · data and indexes' },
                { accessorKey: 'rows', header: 'Rows (estimate)' },
            ]"
    /></UCard>
    <UCard v-else class="mb-6"
        ><template #header><h2 class="text-sm font-medium">Largest tables</h2></template
        ><EmptyState inset title="Table sizes are not available" description="This database does not report the size of its tables." icon="i-tabler-database"
    /></UCard>
    <UCard v-if="hostingRows.length" class="mb-6" :ui="{ body: 'p-0 sm:p-0' }">
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-medium">Your hosting</h2>
                <UBadge :color="hostingSummary.color" variant="subtle">{{ hostingSummary.label }}</UBadge>
            </div>
        </template>
        <ul class="divide-y divide-default">
            <li v-for="row in hostingRows" :key="row.code" class="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-start sm:gap-4">
                <UBadge class="shrink-0 sm:mt-0.5 sm:w-16 justify-center" :color="hostingStates[row.state].color" variant="subtle">{{ hostingStates[row.state].label }}</UBadge>
                <div class="min-w-0 text-sm">
                    <p><span class="font-medium">{{ row.label }}</span> <span class="text-muted">· {{ row.value }}</span></p>
                    <p v-if="row.action" class="data-note mt-1">{{ row.action }}</p>
                </div>
            </li>
        </ul>
    </UCard>
    <UCard class="mb-6">
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-medium">Outgoing e-mail</h2>
                <UBadge :color="mailQueue.suspended ? 'error' : mailQueue.capped ? 'warning' : 'neutral'" variant="subtle">{{ mailQueue.suspended ? "Stopped" : mailQueue.capped ? "Hourly limit reached" : "Running" }}</UBadge>
            </div>
        </template>
        <UAlert
            v-if="mailQueue.suspended"
            class="mb-5"
            color="error"
            variant="subtle"
            icon="i-tabler-mail-off"
            title="Alerts and reports are on hold"
            :description="mailStopped[mailQueue.suspended.category] ?? mailStopped.authentication"
            :actions="[{ label: 'Open Mail', to: page.props.links['settings.mail'], color: 'error', variant: 'outline', size: 'sm' }]"
        />
        <dl class="grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
            <div><dt class="text-muted">Waiting</dt><dd class="font-medium">{{ mailQueue.pending }}</dd></div>
            <div><dt class="text-muted">Sent in 24 h</dt><dd class="font-medium">{{ mailQueue.sent_24h }}</dd></div>
            <div><dt class="text-muted">Failed</dt><dd class="font-medium">{{ mailQueue.failed }}</dd></div>
            <div><dt class="text-muted">Limit per hour</dt><dd class="font-medium">{{ mailQueue.hourly_cap }}</dd></div>
        </dl>
        <p class="data-note mt-4">Alerts and reports leave a few each minute. A message the server could not take is tried again after 5 minutes, 30 minutes and 2 hours. Sent messages are kept 7 days, failed ones 30.</p>
    </UCard>
    <div class="grid lg:grid-cols-2 gap-6 mb-6">
        <UCard :ui="{ body: 'p-0 sm:p-0' }"
            ><template #header
                ><h2 class="text-sm font-medium">
                    Processing status
                </h2></template
            ><UTable class="wide-table"
                :data="processing"
                :columns="[
                    { accessorKey: 'label', header: 'Signal' },
                    { accessorKey: 'value', header: 'Value (UTC)' },
                ]" /></UCard
        ><UCard
            ><template #header
                ><h2 class="text-sm font-medium">Scheduled task</h2></template
            >
            <p class="data-note mb-4">
                Run every minute, or every five minutes if your hosting limits
                the frequency. No permanent worker is needed.
            </p>
            <pre class="code-block"><code>{{cron}}</code></pre>
            <p class="data-note mt-4">
                Add this line to the crontab of the account that owns the
                application. It uses the PHP command line that matches this
                site. If the heartbeat does not advance within five minutes,
                run the part after “&amp;&amp;” in a terminal to see the error;
                errors are also kept in
                <code>storage/logs/cron.log</code>.
            </p></UCard
        >
    </div>
    <UCard v-if="moduleFailures?.length" class="mb-6">
        <template #header>
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-sm font-medium">Module failures</h2>
                <UBadge
                    :color="moduleFailures.some((module) => module.quarantined) ? 'error' : 'warning'"
                    variant="subtle"
                    >{{
                        moduleFailures.some((module) => module.quarantined)
                            ? "In quarantine"
                            : "Needs attention"
                    }}</UBadge
                >
            </div>
        </template>
        <ul class="space-y-3 text-sm">
            <li
                v-for="module in moduleFailures"
                :key="module.id"
                class="flex flex-wrap items-start justify-between gap-2"
            >
                <div>
                    <span class="font-medium">{{ module.name }}</span>
                    <p v-if="module.quarantined" class="text-xs text-muted">
                        Disabled automatically: {{ module.reason }}
                    </p>
                </div>
                <span class="text-muted">{{ module.failures }} failures recorded</span>
            </li>
        </ul>
        <p class="data-note mt-4">
            A module that keeps failing is disabled so that it cannot slow down your
            site. Its data is kept. Enable it again from the Modules page once it is fixed.
        </p>
    </UCard>
    <div v-if="moduleCards?.length" class="grid lg:grid-cols-2 gap-6 mb-6">
        <UCard v-for="card in moduleCards" :key="card.module">
            <template #header>
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-sm font-medium">{{ card.title }}</h2>
                    <UBadge
                        :color="card.status === 'ok' ? 'success' : 'warning'"
                        variant="subtle"
                        >{{
                            card.status === "ok" ? "Working" : "Needs attention"
                        }}</UBadge
                    >
                </div>
            </template>
            <dl class="space-y-2 text-sm">
                <div
                    v-for="item in card.items"
                    :key="item.label"
                    class="flex justify-between gap-4"
                >
                    <dt class="text-muted">{{ item.label }}</dt>
                    <dd>{{ item.value }}</dd>
                </div>
            </dl>
        </UCard>
    </div>
    <p class="data-note mt-5">
        This page does not grant access to individual site reports.
    </p>
</template>
