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
const columns = [{ accessorKey: "path", header: "Address not found" }, { accessorKey: "source", header: "Linked from" }, { accessorKey: "count", header: "Views" }];
const rows = computed(() => props.report.rows.map((row) => ({ ...row, path: row.path === "(other)" ? "Other addresses" : row.path, source: row.source || "Direct or unknown" })));
</script>
<template>
    <ReportHeader title="Broken links" :demo="website.is_demo" :meta="[website.domain, 'Pages not found, and where their links are']">
        <UButton v-if="report.rows.length" :href="exportUrl" external label="Export CSV" icon="i-tabler-download" color="neutral" variant="outline" size="sm" />
    </ReportHeader>
    <div class="legacy-body">
        <div class="mb-4"><DateRange :period="period" :today="today" :timezone="website.timezone" /></div>
        <template v-if="!report.rows.length">
            <EmptyState
                title="No page was missing in this period"
                :description="website.track_404 ? 'A page is counted when it says it is not found. Its link appears here with it.' : 'Turn on “Pages not found” in the tracking setup of this site to count them.'"
                icon="i-tabler-unlink"
            />
            <div v-if="!website.track_404 && siteLinks.tracking" class="mt-4 flex justify-center">
                <UButton :to="siteLinks.tracking" label="Tracking setup" color="neutral" variant="outline" size="sm" />
            </div>
        </template>
        <UCard v-else :ui="{ body: 'p-0 sm:p-0' }">
            <template #header>
                <h2 class="text-sm font-medium">{{ report.total }} {{ report.total === 1 ? "view" : "views" }} of pages not found</h2>
            </template>
            <UTable :data="rows" :columns="columns" />
        </UCard>
    </div>
</template>
