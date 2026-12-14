<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import {confirmAction} from '../confirm.mjs';
import {computed,ref} from 'vue';
import {router,usePage} from '@inertiajs/vue3';
import DateRange from './DateRange.vue';
import FilterBar from './FilterBar.vue';
import TrafficChart from './TrafficChart.vue';
import GoalEditor from './GoalEditor.vue';
import ReportHeader from './ReportHeader.vue';
import {queryUrl,reportFilters} from '../interface-query.mjs';
import {formatMoney} from '../event-values.mjs';
const props=defineProps(['website','siteLinks','canUpdate','can','period','today','goal','definition','report','version','versions','updateUrl','previewUrl','archiveUrl','exportUrl','schedulerStopped']);
const page=usePage(), editing=ref(false);
const sessions=computed(()=>props.report.mode==='sessions');
const metric=computed(()=>sessions.value?'conversions':'hits');
const percent=value=>value===null||value===undefined?'Unavailable':value+' %';
const count=value=>value===null||value===undefined?'Unavailable':value;
const groups=[{key:'source',title:'Source'},{key:'campaign',title:'Campaign'},{key:'country',title:'Country'},{key:'device',title:'Device'}];
// The value of the hits appears only once a hit of the period carried one; it is a label in the site currency, never converted.
const valued=computed(()=>(props.report.amounts?.valued_hits||0)>0);
const money=value=>formatMoney(value,props.report.amounts?.currency);
const columns=title=>[{accessorKey:'label',header:title},{accessorKey:sessions.value?'conversions':'hits',header:sessions.value?'Conversions':'Goal hits'},...(sessions.value?[{accessorKey:'sessions',header:'Sessions'},{accessorKey:'rate',header:'Rate'}]:[]),...(valued.value?[{accessorKey:'amount',header:'Value'},{accessorKey:'average',header:'Average'}]:[])];
const cells=rows=>rows.map(row=>({...row,conversions:count(row.conversions),sessions:count(row.sessions),rate:percent(row.rate),amount:row.valued_hits?money(row.amount):'—',average:row.average===null?'—':money(row.average)}));
const navigate=extras=>router.get(queryUrl(page.props.currentUrl,{...reportFilters(page.url),from:props.period.from,to:props.period.to,version:props.version,...extras}));
const archive=async()=>{if(await confirmAction({title:'Archive this goal?',description:'Its figures remain available.',confirmLabel:'Archive'}))router.delete(props.archiveUrl);};
</script>
<template>
<ReportHeader :title="goal.name" :demo="website.is_demo" :meta="[website.domain,(definition.type==='event'?'Event ':{prefix:'Page starts with ',wildcard:'Page matches '}[definition.match_mode]??'Page ')+definition.value,definition.threshold>1?'Reached on hit '+definition.threshold:null]"><UButton v-if="siteLinks?.goals" :to="queryUrl(siteLinks.goals,{from:period.from,to:period.to})" label="Goals" icon="i-tabler-arrow-left" color="neutral" variant="outline" size="sm"/><UButton v-if="can?.manageMeasurement && !goal.archived_at" label="Edit goal" color="neutral" variant="outline" size="sm" @click="editing=!editing"/><UButton v-if="can?.manageMeasurement && !goal.archived_at" label="Archive" color="neutral" variant="ghost" size="sm" @click="archive"/><UButton :href="exportUrl" external label="Export CSV" icon="i-tabler-download" color="neutral" variant="outline" size="sm"/></ReportHeader>
<UAlert v-if="schedulerStopped" color="error" variant="subtle" icon="i-tabler-clock-pause" title="The scheduler is not running" description="Goals are counted by the scheduler: until it runs again, these figures stay as they are. Check Health." class="mb-5"/>
<UAlert v-if="!sessions" color="warning" variant="subtle" title="Session measurement required" description="Conversions and the conversion rate need session measurement. In pageview mode only the hits on the goal are counted. Session measurement remains subject to your consent configuration." :actions="canUpdate && siteLinks?.edit?[{label:'Site settings',to:siteLinks.edit,color:'neutral',variant:'outline',size:'sm'}]:[]" class="mb-5"/>
<UCard v-if="editing" class="mb-5"><GoalEditor :initial="{...definition,name:goal.name}" :url="updateUrl" :preview-url="previewUrl" :editing="true" @saved="editing=false"/></UCard>
<div class="flex flex-wrap justify-between gap-4 items-center mb-4"><DateRange :period="period" :today="today" :timezone="website.timezone"/><USelect :model-value="Number(version)" :items="versions.map(value=>({value:Number(value),label:'Version '+value}))" aria-label="Goal version" @update:model-value="value=>navigate({version:value})"/></div>
<FilterBar :period="period" :site-links="siteLinks"/>
<UAlert v-if="report.coverage.status!=='available'" role="status" :color="report.coverage.status==='rebuilding'?'info':'warning'" variant="subtle" :icon="report.coverage.status==='rebuilding'?'i-tabler-refresh':'i-tabler-alert-triangle'" :title="report.coverage.status==='rebuilding'?'Figures being rebuilt':'Partial coverage'" :description="report.coverage.message" class="mt-3 mb-5"/>
<div class="grid sm:grid-cols-3 gap-4 mt-5 mb-5" :class="valued?'xl:grid-cols-5':''"><UCard><span class="metric-label">{{sessions?'Conversions':'Goal hits'}}</span><strong class="metric-value">{{sessions?count(report.totals.conversions):report.totals.hits}}</strong></UCard><UCard><span class="metric-label">Sessions</span><strong class="metric-value">{{count(report.totals.sessions)}}</strong></UCard><UCard><span class="metric-label">Conversion rate</span><strong class="metric-value">{{percent(report.totals.rate)}}</strong></UCard><template v-if="valued"><UCard><span class="metric-label">Value</span><strong class="metric-value">{{money(report.amounts.total)}}</strong></UCard><UCard><span class="metric-label">Average value</span><strong class="metric-value">{{money(report.amounts.average)}}</strong></UCard></template></div>
<p v-if="valued" class="text-xs text-muted -mt-3 mb-5">Value adds up every hit that carried one, so a session that orders twice counts two orders but one conversion. Amounts are as sent by your site, in {{report.amounts.currency||'the currency of your site'}}, not converted and not an accounting record.</p>
<div class="grid 2xl:grid-cols-2 gap-5"><UCard v-for="group in groups" :key="group.key" :ui="{body:'p-0 sm:p-0'}"><template #header><h2 class="text-sm font-medium">By {{group.title.toLowerCase()}} (first touch)</h2></template><UTable v-if="report.breakdown[group.key].length" :data="cells(report.breakdown[group.key])" :columns="columns(group.title)"/><p v-else class="px-6 py-4 text-sm text-muted">No {{sessions?'conversion':'hit'}} with a known {{group.title.toLowerCase()}} in this selection.</p></UCard></div>
<UCard class="mt-5"><template #header><h2 class="text-sm font-medium">{{sessions?'Conversions':'Goal hits'}} over time</h2></template><TrafficChart :series="report.series" :metric="metric"/></UCard>
</template>
