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
import DateRange from "./DateRange.vue";
import ReportHeader from "./ReportHeader.vue";
import EmptyState from "./EmptyState.vue";

const props = defineProps(["website", "siteLinks", "period", "today", "report", "exportUrl"]);
const columns = [{ accessorKey: "message", header: "Error" }, { accessorKey: "where", header: "Page" }, { accessorKey: "browsers", header: "Browsers" }, { accessorKey: "last", header: "Last seen" }, { accessorKey: "count", header: "Times" }];
const rows = computed(() => props.report.rows.map((row) => ({
    ...row,
    message: row.message === "(other)" ? "Other errors" : row.message,
    where: row.pages > 1 ? `${row.page} +${row.pages - 1}` : row.page,
    browsers: row.browsers.join(", "),
})));
</script>
<template>
    <ReportHeader title="Errors" :demo="website.is_demo" :meta="[website.domain, 'JavaScript errors your visitors met']">
        <UButton v-if="report.rows.length" :href="exportUrl" external label="Export CSV" icon="i-tabler-download" color="neutral" variant="outline" size="sm" />
    </ReportHeader>
    <div class="legacy-body">
        <div class="mb-4"><DateRange :period="period" :today="today" :timezone="website.timezone" /></div>
        <template v-if="!report.rows.length">
            <EmptyState
                title="No error in this period"
                :description="website.track_errors ? 'An error of a page appears here with its message, its place in the code and the browsers that met it.' : 'Turn on “JavaScript errors” in the settings of this site to count them.'"
                icon="i-tabler-bug"
            />
            <div v-if="!website.track_errors && siteLinks.edit" class="mt-4 flex justify-center">
                <UButton :to="siteLinks.edit" label="Site settings" color="neutral" variant="outline" size="sm" />
            </div>
        </template>
        <UCard v-else :ui="{ body: 'p-0 sm:p-0' }">
            <template #header>
                <h2 class="text-sm font-medium">{{ report.total }} {{ report.total === 1 ? "error" : "errors" }}</h2>
            </template>
            <UTable :data="rows" :columns="columns" class="wide-table">
                <template #message-cell="{ row }">
                    <code class="whitespace-normal">{{ row.original.message }}</code>
                    <span v-if="row.original.source" class="block text-xs text-muted">{{ row.original.source }}</span>
                </template>
            </UTable>
        </UCard>
    </div>
</template>
