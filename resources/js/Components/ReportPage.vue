<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, ref, watch } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import FilterBar from "./FilterBar.vue";
import ReportHeader from "./ReportHeader.vue";
import TrafficChart from "./TrafficChart.vue";
import DateRange from "./DateRange.vue";
import BreakdownTable from "./BreakdownTable.vue";
import ClientReport from "./ClientReport.vue";
import CampaignTable from "./CampaignTable.vue";
import EmptyState from "./EmptyState.vue";
import { queryUrl, reportFilters } from "../interface-query.mjs";
import { describeComparison, comparisonRows } from "../comparison.mjs";
import { chartMarkers, describeContinuity, moduleChartMarkers } from "../continuity.mjs";
import { reportSummary } from "../report-summary.mjs";
import { rangeLabel, sourceGroups } from "../home/site-home.mjs";
const props = defineProps([
    "continuity",
    "moduleMarkers",
    "website",
    "canUpdate",
    "siteLinks",
    "section",
    "report",
    "period",
    "today",
    "series",
    "comparison",
    "dimension",
    "dimensions",
    "dimensionReport",
    "breakdowns",
    "recent",
    "receptionTotals",
    "technologyCoverage",
    "countryContext",
]);
const page = usePage();
const current = computed(() => props.section || "overview"),
    overview = computed(() => current.value === "overview"),
    isSessions = computed(() => current.value === "sessions"),
    isRecent = computed(() => current.value === "realtime"),
    isDimension = computed(
        () => !overview.value && !isSessions.value && !isRecent.value,
    );
// Entry and exit pages count sessions (sessions mode only), not pageviews.
const sessionDimension = computed(() => ["entry_path", "exit_path"].includes(props.dimension));
const pageTabs = [
    { key: "path", label: "Popular", icon: "i-tabler-file" },
    { key: "entry_path", label: "Entry", icon: "i-tabler-login-2" },
    { key: "exit_path", label: "Exit", icon: "i-tabler-logout-2" },
];
const metric = ref(
    isSessions.value || sessionDimension.value
        ? "sessions"
        : current.value === "events"
          ? "custom_events"
          : "pageviews",
);
watch(sessionDimension, (sessions) => {
    if (current.value === "pages") metric.value = sessions ? "sessions" : "pageviews";
});
const sessionNotice = computed(() => {
    if (!sessionDimension.value) return null;
    if (props.report.totals.sessions === null) return { title: "Session measurement required", description: "Entry and exit pages need sessions mode. In pageviews mode, visits have no identifier, so where they begin and end is not known." };
    if (Object.keys(props.period.filters || {}).length) return { title: "Not available with filters", description: "Entry and exit pages cannot be cross-filtered. Remove the filters to see them." };
    return null;
});
// Engaged visits: at least two pages, a named event or a conversion, counted once the visit has ended.
const engagedCaption = computed(() => {
    const { sessions, engaged_sessions: engaged } = props.report.totals;
    if (engaged === null) return "Session measurement unavailable";
    const share = sessions ? `${Math.round((engaged * 100) / sessions)} % of sessions · ` : "";
    return `${share}2+ pages, an event or a conversion`;
});
const series = computed(() =>
    isDimension.value
        ? props.dimensionReport?.series || []
        : props.series || [],
);
const labels = {
    pageviews: "Pageviews",
    sessions: "Sessions started",
    custom_events: "Custom events",
};
const rows = computed(() =>
    isDimension.value
        ? props.dimensionReport?.data || []
        : props.dimensions || [],
);
const query = computed(() => ({
    from: props.period.from,
    to: props.period.to,
    ...reportFilters(page.url),
}));
const exportUrl = computed(() =>
    queryUrl(props.siteLinks.export, {
        ...query.value,
        ...(isDimension.value ? { dimension: props.dimension } : {}),
    }),
);
const value = ref(reportFilters(page.url).filters?.[props.dimension]?.[0] || reportFilters(page.url).value || '');
watch(() => page.url, () => {value.value = reportFilters(page.url).filters?.[props.dimension]?.[0] || reportFilters(page.url).value || '';});
const filter = () => {
    const filters = {...(reportFilters(page.url).filters || {})};
    if (value.value) filters[props.dimension] = [value.value];
    else delete filters[props.dimension];
    router.get(queryUrl(page.props.currentUrl, {...query.value,filters,value:null}),{}, {preserveScroll:true,preserveState:true});
};
const headings = {
    path: "Popular pages",
    entry_path: "Entry pages",
    exit_path: "Exit pages",
    source: "Sources",
    campaign: "Campaigns",
    device: "Devices",
    event: "Custom events",
    country: "Countries",
};
const format = (value) =>
    value === null ? "—" : new Intl.NumberFormat("en").format(value);
const variationIcons = {
    up: "i-tabler-arrow-up-right",
    down: "i-tabler-arrow-down-right",
    flat: "i-tabler-minus",
};
const variationOf = (key) => {
    const change = describeComparison(
        props.report.totals[key],
        props.comparison?.totals?.[key] ?? null,
        props.comparison?.reliability?.[key],
    );
    return {
        ...change,
        icon: variationIcons[change.direction],
    };
};
const regions = new Intl.DisplayNames(["en"], { type: "region" });
const regionName = (code) => {
    try {
        return regions.of(code) ?? code;
    } catch {
        return code;
    }
};
// The sentence under the title: totals and their move for the overview, the first values of a breakdown otherwise.
const summary = computed(() => {
    if (isRecent.value || isSessions.value || !props.report?.totals) return null;
    const range = rangeLabel(props.period, props.today);
    if (overview.value) {
        const change = variationOf("pageviews");
        const percent = change.percent ? Number(String(change.percent).replace(/[^0-9.]/g, "")) : null;
        return reportSummary({
            kind: "overview",
            total: props.report.totals.pageviews,
            sessions: props.report.totals.sessions,
            change: percent && change.direction !== "flat" ? { direction: change.direction, percent } : null,
            range,
        });
    }
    const kind = { pages: "pages", sources: "sources", countries: "countries" }[current.value];
    if (!kind || sessionDimension.value) return null;
    const data = (props.dimensionReport?.data ?? []).map((row) => ({ ...row, label: current.value === "countries" ? regionName(row.value) : (row.label ?? row.value) }));
    return reportSummary({ kind, total: props.dimensionReport?.totals?.pageviews ?? props.report.totals.pageviews, rows: data, range });
});
// The groups of sources, as one stacked bar above the table.
const sourceStack = computed(() => {
    if (current.value !== "sources") return [];
    const data = props.dimensionReport?.data ?? [];
    return sourceGroups(data, data.reduce((sum, row) => sum + row.count, 0));
});
const chartKeys = computed(() =>
    overview.value ? Object.keys(labels) : [metric.value],
);
const chartColumns = computed(() => [
    { accessorKey: "label", header: "Period" },
    ...chartKeys.value.flatMap((key) => [
        { accessorKey: key, header: labels[key] },
        ...(props.comparison
            ? [
                  {
                      accessorKey: `previous_${key}`,
                      header: `Previous ${labels[key].toLowerCase()}`,
                      cell: ({ row }) => format(row.original[`previous_${key}`]),
                  },
              ]
            : []),
    ]),
    ...(props.comparison
        ? [
              {
                  accessorKey: "previous_label",
                  header: "Previous date",
                  cell: ({ row }) => row.original.previous_label ?? "—",
              },
          ]
        : []),
]);
const chartRows = computed(() =>
    comparisonRows(props.series, props.comparison?.series, chartKeys.value),
);
const breaks = computed(() => chartMarkers(props.series, props.continuity, metric.value)),
    notes = computed(() => moduleChartMarkers(props.series, props.moduleMarkers)),
    markers = computed(() => [...breaks.value, ...notes.value]),
    changes = computed(() => describeContinuity(props.continuity));
const recentColumns = [
    { accessorKey: "event_name", header: "Event" },
    { accessorKey: "path", header: "Page" },
    { accessorKey: "received_at", header: "Received (UTC)" },
];
const notesOpen = ref(false),
    dataOpen = ref(false);
// The facts under the title: when the figures were last consolidated, or that they are still waiting.
const freshnessText = computed(() =>
    isRecent.value
        ? "Last 15 minutes, before consolidation"
        : props.report.freshness.pending
          ? "Consolidation pending"
          : props.report.freshness.aggregated_at
            ? `Consolidated ${lastConsolidation.value}`
            : "Not yet consolidated",
);
// Export and site settings share one menu, so the header keeps a single row of controls.
const moreItems = computed(() => [
    [
        {
            label: isDimension.value ? "Export table CSV" : "Export daily CSV",
            icon: "i-tabler-download",
            to: exportUrl.value,
            external: true,
        },
        ...(current.value === "events"
            ? [
                  {
                      label: "Event properties",
                      icon: "i-tabler-list-details",
                      to: queryUrl(props.siteLinks.events + "/properties", { from: props.period.from, to: props.period.to }),
                  },
              ]
            : []),
    ],
    ...(props.canUpdate
        ? [[{ label: "Site settings", icon: "i-tabler-settings", to: props.siteLinks.edit }]]
        : []),
]);
const lastConsolidation = computed(() =>
    props.report.freshness.aggregated_at
        ? new Intl.DateTimeFormat("en", {
              month: "short",
              day: "numeric",
              hour: "2-digit",
              minute: "2-digit",
              timeZone: props.website.timezone,
          }).format(new Date(props.report.freshness.aggregated_at))
        : "Not yet consolidated",
);
</script>
<template>
    <ReportHeader
        :title="
            overview
                ? 'Overview'
                : isRecent
                  ? 'Recent activity'
                  : isSessions
                    ? 'Sessions'
                    : current === 'devices'
                      ? 'Devices & browsers'
                      : headings[dimension]
        "
        :demo="website.is_demo"
        :meta="[website.timezone, freshnessText]"
    >
        <template v-if="summary" #summary
            ><template v-for="(piece, index) in summary" :key="index"><b v-if="piece.strong">{{ piece.text }}</b
            ><template v-else>{{ piece.text }}</template></template></template
        >
        <DateRange
            v-if="!isRecent"
            :period="period"
            :today="today"
            :timezone="website.timezone"
            :comparable="overview"
        />
        <FilterBar
            v-if="!isRecent"
            part="button"
            :period="period"
            :site-links="siteLinks"
            :active-dimension="dimension"
        />
        <UButton
            v-if="isRecent"
            icon="i-tabler-refresh"
            color="neutral"
            variant="outline"
            size="sm"
            label="Refresh"
            @click="router.reload({ preserveScroll: true })"
        />
        <UDropdownMenu
            v-else
            :items="moreItems"
            :content="{ align: 'end' }"
        >
            <UButton
                icon="i-tabler-dots"
                color="neutral"
                variant="outline"
                size="sm"
                aria-label="More actions: export and settings"
            />
        </UDropdownMenu>
        <template v-if="!isRecent" #below>
            <FilterBar
                part="chips"
                :period="period"
                :site-links="siteLinks"
                :active-dimension="dimension"
            />
        </template>
    </ReportHeader>
    <UAlert v-if="report.segment_coverage && report.segment_coverage.status !== 'available'" color="warning" variant="subtle" :description="report.segment_coverage.message" class="mb-5" />
    <UAlert
        v-if="!isRecent && report.freshness.pending"
        icon="i-tabler-clock"
        title="Consolidation pending"
        description="New events are waiting for the next consolidation. Reports are incomplete until it finishes."
        color="warning"
        variant="subtle"
        class="mb-5"
    />
    <template v-if="isRecent">
        <p class="text-sm text-muted mb-6">
            Reception check · confirmed events from the last 15 minutes,
            separate from consolidated reports.
        </p>
        <div class="grid sm:grid-cols-3 gap-3 mb-6">
            <UCard
                v-for="[key, label] in [
                    ['events', 'Events received'],
                    ['pageviews', 'Pageviews'],
                    ['custom_events', 'Custom events'],
                ]"
                :key="key"
                ><span class="metric-label">{{ label }}</span
                ><strong class="metric-value">{{
                    format(receptionTotals[key])
                }}</strong></UCard
            >
        </div>
        <UCard :ui="{ body: 'p-0 sm:p-0' }"
            ><UTable
                :data="recent || []"
                :columns="recentColumns"
                empty="No events received in the last fifteen minutes."
                ><template #event_name-cell="{ row }">{{
                    row.original.event_name || "Pageview"
                }}</template></UTable
            >
            <p class="text-xs text-muted p-4 border-t border-default">
                Latest 100 events · updates when refreshed · no visitor
                identifiers displayed
            </p></UCard
        >
    </template>
    <ClientReport v-else-if="current === 'devices'" v-bind="props" />
    <template v-else>
        <div v-if="current === 'pages'" class="flex flex-wrap items-center gap-4 mb-6">
            <UButtonGroup
                ><UButton
                    v-for="tab in pageTabs"
                    :key="tab.key"
                    :label="tab.label"
                    :icon="tab.icon"
                    :variant="dimension === tab.key ? 'soft' : 'ghost'"
                    :color="dimension === tab.key ? 'primary' : 'neutral'"
                    :aria-pressed="dimension === tab.key"
                    @click="
                        router.get(
                            queryUrl(siteLinks.pages, {
                                ...reportFilters(page.url),
                                from: period.from,
                                to: period.to,
                                dimension: tab.key === 'path' ? null : tab.key,
                                value: null,
                            }),
                        )
                    " /></UButtonGroup
            >
        </div>
        <UAlert
            v-if="sessionNotice"
            color="neutral"
            variant="soft"
            icon="i-tabler-info-circle"
            :title="sessionNotice.title"
            :description="sessionNotice.description"
            class="mb-5"
        />
        <div :class="['report-composition', 'composition-' + current]">
            <template v-if="current === 'countries'"
                ><UAlert
                    color="neutral"
                    variant="soft"
                    icon="i-tabler-world"
                    :title="`Country coverage: ${report.availability.countries}`"
                    :description="`${format(report.coverage.country_pageviews)} of ${format(report.totals.pageviews)} pageviews measured. Unknown countries are not placed on the map.`"
                    class="mb-5"
                />
                <div class="report-panel chart-panel mb-6">
                    <header class="panel-heading">
                        <h2>Explore your audience</h2>
                        <UButton
                            v-if="value"
                            :label="'Clear ' + value"
                            icon="i-tabler-x"
                            color="neutral"
                            variant="soft"
                            size="xs"
                            @click="
                                value = '';
                                filter();
                            "
                        />
                    </header>
                    <TrafficChart
                        map
                        :countries="countryContext"
                        :selected-country="query.filters?.country || value"
                        :filter-url="
                            queryUrl(siteLinks.countries, {
                                ...reportFilters(page.url),
                                from: period.from,
                                to: period.to,
                            })
                        "
                    />
                    <p class="text-xs text-muted px-6 pb-4">
                        <a
                            href="https://db-ip.com"
                            rel="noreferrer"
                            class="underline"
                            >IP Geolocation by DB-IP</a
                        >
                        · country approximation only
                    </p>
                </div></template
            >
            <div v-if="sourceStack.length" class="report-panel source-panel mb-6">
                <header class="panel-heading">
                    <h2>Where traffic comes from</h2>
                    <span class="panel-note">{{ format(sourceStack.reduce((sum, group) => sum + group.count, 0)) }} attributed pageviews · {{ rows.length }} {{ rows.length === 1 ? "source" : "sources" }}</span>
                </header>
                <div class="source-stack">
                    <div v-for="group in sourceStack" :key="group.label" :class="`sh-tone-${group.tone}`" :style="{ flex: group.count }" :title="`${group.label} ${group.share} %`">
                        <span>{{ group.label }} {{ group.share }} %</span>
                    </div>
                </div>
            </div>
            <div
                class="report-panel chart-panel report-trend"
                :class="{ 'compact-trend': isDimension }"
            >
                <div
                    v-if="overview"
                    class="metric-grid border-b border-default"
                    :class="{ 'has-four': report.totals.engaged_sessions !== undefined }"
                >
                    <button
                        v-for="[key, label] in Object.entries(labels)"
                        :key="key"
                        type="button"
                        class="metric-cell"
                        :aria-pressed="metric === key"
                        @click="metric = key"
                    >
                        <span class="metric-label"
                            >{{ label
                            }}<UBadge
                                v-if="
                                    key === 'sessions' &&
                                    report.availability.sessions === 'partial'
                                "
                                color="warning"
                                variant="subtle"
                                size="xs"
                                >Partial</UBadge
                            ></span
                        ><strong class="metric-value">{{
                            format(report.totals[key])
                        }}</strong
                        ><span v-if="comparison" class="metric-comparison"
                            ><span class="metric-previous"
                                >Previous: {{ variationOf(key).previousText }}
                                <template v-if="variationOf(key).deltaText"
                                    >({{ variationOf(key).deltaText }})</template
                                ></span
                            ><span
                                v-if="variationOf(key).percent"
                                class="metric-variation"
                                :class="`is-${variationOf(key).direction}`"
                                ><UIcon
                                    :name="variationOf(key).icon"
                                    class="size-3.5"
                                    aria-hidden="true"
                                />{{ variationOf(key).percent
                                }}<span class="sr-only">
                                    {{ variationOf(key).label }}</span
                                ></span
                            ><span
                                v-else-if="variationOf(key).reasonText"
                                class="metric-reason"
                                >{{ variationOf(key).reasonText }}</span
                            ></span
                        ><span class="metric-caption">{{
                            key === "pageviews"
                                ? "Pages viewed in this period"
                                : key === "sessions"
                                  ? report.totals.sessions === null
                                      ? "Session measurement unavailable"
                                      : "Counted at the first pageview"
                                  : "Actions tracked on your site"
                        }}</span>
                    </button>
                    <div
                        v-if="report.totals.engaged_sessions !== undefined"
                        class="metric-cell"
                    >
                        <span class="metric-label">Engaged visits</span
                        ><strong class="metric-value">{{
                            format(report.totals.engaged_sessions)
                        }}</strong
                        ><span class="metric-caption">{{ engagedCaption }}</span>
                    </div>
                </div>
                <div
                    v-else-if="isSessions"
                    class="metric-grid border-b border-default"
                >
                    <div class="metric-cell">
                        <span class="metric-label">Sessions started</span
                        ><strong class="metric-value">{{
                            format(report.totals.sessions)
                        }}</strong>
                    </div>
                    <div class="metric-cell">
                        <span class="metric-label">Measured pageviews</span
                        ><strong class="metric-value">{{
                            format(report.coverage.measured_pageviews)
                        }}</strong>
                    </div>
                    <div class="metric-cell">
                        <span class="metric-label">Session coverage</span
                        ><strong class="metric-value !text-base capitalize">{{
                            report.availability.sessions
                        }}</strong>
                    </div>
                </div>
                <div
                    v-else
                    class="grid grid-cols-2 sm:grid-cols-3 border-b border-default"
                >
                    <div class="metric-cell">
                        <span class="metric-label">{{
                            dimension === "event"
                                ? "Tracked events"
                                : sessionDimension
                                  ? "Sessions"
                                  : "Attributed pageviews"
                        }}</span
                        ><strong class="metric-value">{{
                            format(dimensionReport.total)
                        }}</strong>
                    </div>
                    <div class="metric-cell">
                        <span class="metric-label">{{
                            dimension === "country"
                                ? "Country groups"
                                : dimension === "event"
                                  ? "Event names"
                                  : headings[dimension]
                        }}</span
                        ><strong class="metric-value">{{
                            format(dimensionReport.distinct_values)
                        }}</strong>
                    </div>
                    <p class="data-note hidden sm:flex items-center px-6 py-5">
                        {{
                            sessionDimension
                                ? dimension === "exit_path"
                                    ? "A visit ends after 30 minutes without activity. Counted on the day it started."
                                    : "The first page of each visit, counted on the day it started."
                                : value
                                  ? "Filtered by exact value. Chart and CSV use the same selection."
                                  : "Only events with this dimension collected are included."
                        }}
                    </p>
                </div>
                <div class="panel-heading !border-0">
                    <h2>
                        {{
                            overview
                                ? "Activity over time"
                                : isSessions
                                  ? "When sessions started"
                                  : sessionDimension
                                    ? "Visits over time"
                                    : {
                                        pages: "Pageviews over time",
                                        sources: "Source traffic",
                                        campaigns: "Campaign activity",
                                        countries: "Country traffic",
                                        events: "Event activity",
                                    }[current]
                        }}
                    </h2>
                    <p class="chart-legend">
                        <span
                            >{{ labels[metric].toLowerCase() }} ·
                            {{ !isDimension && period.granularity === "hour" ? "hourly" : "daily" }}</span
                        ><span v-if="comparison?.series?.length" class="is-previous">previous period</span>
                    </p>
                </div>
                <TrafficChart
                    :series="series"
                    :metric="metric"
                    :comparison="comparison?.series"
                    :markers="markers"
                />
                <p v-if="breaks.length" class="text-xs text-muted px-6 pb-3">
                    Dotted lines mark a change after which figures are not
                    comparable: {{ breaks.map((marker) => marker.description).join("; ") }}.
                </p>
                <p v-if="notes.length" class="text-xs text-muted px-6 pb-3">
                    Dashed lines mark notes: {{ notes.map((marker) => marker.description).join("; ") }}.
                </p>
                <UCollapsible
                    v-model:open="dataOpen"
                    class="border-t border-default"
                    ><UButton
                        color="neutral"
                        variant="ghost"
                        size="xs"
                        :icon="
                            dataOpen
                                ? 'i-tabler-chevron-down'
                                : 'i-tabler-chevron-right'
                        "
                        label="View chart data"
                        class="m-3" /><template #content
                        ><UTable
                            :data="chartRows"
                            :columns="chartColumns" /></template
                ></UCollapsible>
            </div>
            <div
                v-if="!isSessions"
                :class="overview ? 'grid lg:grid-cols-2 gap-6 mt-6' : 'mt-6'"
            >
                <div class="report-panel">
                    <header class="panel-heading">
                        <h2>{{ headings[dimension] }}</h2>
                    </header>
                    <CampaignTable
                        v-if="dimension === 'campaign' && !overview"
                        :rows="rows"
                        :total="dimensionReport.total"
                        :report-url="page.props.currentUrl"
                        :query="query"
                    />
                    <EmptyState
                        v-else-if="dimension === 'event' && !overview && !rows.length"
                        inset
                        title="No custom events yet"
                        description="Named actions will appear here when your website sends them."
                        icon="i-tabler-bolt"
                    />
                    <div
                        v-else-if="dimension === 'event' && !overview"
                        class="event-grid"
                    >
                        <button
                            v-for="row in rows"
                            :key="row.value"
                            class="event-card"
                            type="button"
                            @click="
                                value = row.value;
                                filter();
                            "
                        >
                            <UIcon
                                name="i-tabler-bolt"
                                class="size-5 text-primary"
                            /><span class="text-sm font-medium break-all">{{
                                row.value
                            }}</span
                            ><strong
                                class="text-2xl font-medium tabular-nums"
                                >{{ format(row.count) }}</strong
                            ><span class="text-xs text-muted"
                                >{{
                                    dimensionReport.total
                                        ? (
                                              (row.count /
                                                  dimensionReport.total) *
                                              100
                                          ).toFixed(1)
                                        : 0
                                }}% of events
                                <UIcon name="i-tabler-arrow-up-right"
                            /></span></button
                        >
                    </div>
                    <BreakdownTable
                        v-else
                        :rows="rows"
                        :type="dimension"
                        :total="
                            overview
                                ? report.totals.pageviews
                                : dimensionReport.total
                        "
                        :compact="overview"
                        :report-url="
                            overview
                                ? siteLinks.pages
                                : sessionDimension
                                  ? null
                                  : page.props.currentUrl
                        "
                        :query="query"
                    />
                </div>
                <div v-if="overview" class="report-panel">
                    <header class="panel-heading">
                        <h2>Sources</h2>
                    </header>
                    <BreakdownTable
                        :rows="breakdowns.source"
                        type="source"
                        :total="report.totals.pageviews"
                        compact
                        :report-url="siteLinks.sources"
                        :query="query"
                    />
                </div>
            </div>
        </div>
        <UCollapsible v-model:open="notesOpen" class="mt-6"
            ><UButton
                color="neutral"
                variant="ghost"
                icon="i-tabler-info-circle"
                trailing-icon="i-tabler-chevron-down"
                label="About these numbers"
                size="sm"
            /><template #content
                ><div
                    class="data-note p-5 border border-default rounded-md mt-2 space-y-2"
                >
                    <p>
                        Sessions are not people. Session measurement:
                        {{ report.availability.sessions }}. Unavailable periods
                        are not reconstructed.
                    </p>
                    <p>
                        Source, campaign and device coverage:
                        {{ report.availability.dimensions }}. Country coverage:
                        {{ report.availability.countries }}.
                    </p>
                    <p>
                        UTM-first attribution applies from
                        {{ report.attribution_v2_since || "this version" }}.
                        Earlier Direct traffic cannot be reconstructed.
                    </p>
                    <p v-if="!changes.length">
                        No change of measurement settings in this period.
                    </p>
                    <template v-else>
                        <p>
                            Changes of measurement settings in this period
                            (dates in the site's timezone, {{ website.timezone }}):
                        </p>
                        <ul class="list-disc ml-5">
                            <li v-for="change in changes" :key="change.key">
                                {{ change.date }} · {{ change.label }}
                                ({{ change.scopeText }}).
                                {{ change.sentence }}
                            </li>
                        </ul>
                    </template>
                </div></template
            ></UCollapsible
        >
    </template>
</template>
