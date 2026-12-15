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
import {computed,ref,watch,onBeforeUnmount} from 'vue';
import {router,usePage} from '@inertiajs/vue3';
import DateRange from './DateRange.vue';
import FilterBar from './FilterBar.vue';
import SankeyChart from './SankeyChart.vue';
import FunnelEditor from './FunnelEditor.vue';
import ReportHeader from './ReportHeader.vue';
import EmptyState from './EmptyState.vue';
import {queryUrl,reportFilters} from '../interface-query.mjs';
import {pollReport} from '../report-poll.mjs';
const props=defineProps(['website','siteLinks','canUpdate','can','period','today','funnel','steps','version','versions','start','job','reportLinks','updateUrl','archiveUrl','calculateUrl']);
const page=usePage(), status=ref(props.job), editing=ref(false), pollError=ref(false), startType=ref(props.start?.type || 'path'), startValue=ref(props.start?.value || '/');
const n=value=>new Intl.NumberFormat('en').format(value??0), data=computed(()=>status.value?.data), isFunnel=computed(()=>!!props.funnel);
const labels=computed(()=>Object.fromEntries((data.value?.nodes || []).map(node=>[node.name,node.label])));
const transitions=computed(()=>(data.value?.links || []).map(link=>({source:labels.value[link.source],target:labels.value[link.target],sessions:link.value})));
let stopPolling=()=>{}, controller;
const fetchStatus=async()=>{controller?.abort();controller=new AbortController();const response=await fetch(props.reportLinks.status,{signal:controller.signal,headers:{Accept:'application/json'}});if(!response.ok)throw Error(String(response.status));return response.json();};
watch(()=>props.job,job=>{
 stopPolling();status.value=job;pollError.value=false;
 if(!job || ['ready','error'].includes(job.status))return;
 stopPolling=pollReport({fetchStatus,onStatus:value=>{status.value=value;pollError.value=false;},onError:final=>{pollError.value=final?'final':true;}});
},{immediate:true});
onBeforeUnmount(()=>{stopPolling();controller?.abort();});
const navigate=extras=>router.get(queryUrl(page.props.currentUrl,{...reportFilters(page.url),from:props.period.from,to:props.period.to,version:props.version,start_type:startType.value,start_value:startValue.value,...extras}));
const archive=async()=>{if(await confirmAction({title:'Archive this funnel?',description:'Its definitions remain available.',confirmLabel:'Archive'}))router.delete(props.archiveUrl);};
</script>
<template>
<ReportHeader :title="isFunnel?funnel.name:'Journeys'" :demo="website.is_demo" :meta="[website.domain,isFunnel?'Ordered steps, intermediate actions allowed':'Actions after an entry point']"><UButton v-if="isFunnel&&siteLinks?.funnels" :to="queryUrl(siteLinks.funnels,{from:period.from,to:period.to})" label="Funnels" icon="i-tabler-arrow-left" color="neutral" variant="outline" size="sm"/><UButton v-if="job" label="Refresh report" icon="i-tabler-refresh" color="neutral" variant="ghost" size="sm" @click="router.post(calculateUrl,{...reportFilters(page.url),from:period.from,to:period.to,version,start_type:startType,start_value:startValue})"/><UButton v-if="isFunnel && can?.manageMeasurement && !funnel.archived_at" label="Edit funnel" color="neutral" variant="outline" size="sm" @click="editing=!editing"/><UButton v-if="isFunnel && can?.manageMeasurement && !funnel.archived_at" label="Archive" color="neutral" variant="ghost" size="sm" @click="archive"/><UButton v-if="status?.status==='ready'" :href="reportLinks.export" external label="Export CSV" icon="i-tabler-download" color="neutral" variant="outline" size="sm"/></ReportHeader>
<UAlert v-if="website.tracking_mode!=='sessions'" color="warning" variant="subtle" title="Session measurement required" description="Actions cannot be connected in identifier-free pageview mode. Session measurement remains subject to your consent configuration." :actions="canUpdate?[{label:'Site settings',to:siteLinks.edit,color:'neutral',variant:'outline',size:'sm'}]:[]" class="mb-5"/>
<UCard v-if="editing" class="mb-5"><FunnelEditor :initial="funnel" :steps="steps" :url="updateUrl" :editing="true" @saved="editing=false"/></UCard>
<div class="flex flex-wrap justify-between gap-4 items-center mb-4"><DateRange :period="period" :today="today" :timezone="website.timezone"/><USelect v-if="isFunnel" :model-value="version" :items="versions.map(value=>({value,label:'Version '+value}))" aria-label="Funnel version" @update:model-value="value=>navigate({version:value})"/></div>
<form v-if="!isFunnel" class="flex flex-wrap items-end gap-3 mb-5" @submit.prevent="navigate({})"><UFormField label="Starting action"><USelect v-model="startType" :items="[{value:'path',label:'Page path'},{value:'event',label:'Named event'}]"/></UFormField><UFormField label="Exact value"><UInput v-model="startValue" required maxlength="512"/></UFormField><UButton type="submit" label="Explore" icon="i-tabler-route"/></form>
<FilterBar :period="period" :site-links="siteLinks" journey/>
<p class="text-xs text-muted mt-3 mb-5 max-w-[72ch]">Filters match the entry action; intermediate actions remain in the sequence. Sessions are counted once. Reports use retained raw events and may include steps completed after the selected end date.</p>
<UAlert v-if="pollError" title="Status unavailable" :description="pollError==='final'?'The calculation continues on the scheduler. Reload the page to check it again.':'Retrying automatically. The calculation continues on the scheduler.'" color="warning" variant="subtle" class="mb-5"/>
<UAlert v-if="status && !['ready','error'].includes(status.status)" color="neutral" title="Calculating session flows" :description="`${status.scanned_events} events scanned · ${status.status}. The scheduler processes small resumable batches. Check Health if this does not advance.`" class="mb-5"/>
<UAlert v-if="status?.status==='error'" title="Calculation failed" :description="status.error" color="error" class="mb-5"/>
<template v-if="data"><UAlert v-if="data.coverage.status!=='available'" title="Partial coverage" :description="data.coverage.message+' Excluded sessions: '+data.coverage.excluded_sessions" color="warning" variant="subtle" class="mb-5"/><div class="fun-tiles"><div class="fun-tile"><span class="metric-label">Entered</span><strong class="metric-value">{{n(data.entries)}}</strong><p>{{isFunnel?'sessions that reached step 1':'sessions that started here'}}</p></div><div v-if="isFunnel" class="fun-tile"><span class="metric-label">Converted</span><strong class="metric-value">{{n(data.conversions)}}</strong><p>sessions that reached the last step</p></div><div v-if="isFunnel" class="fun-tile is-brand"><span class="metric-label">Conversion · closed outcomes</span><strong class="metric-value">{{data.conversion_rate===null?'—':data.conversion_rate+' %'}}</strong><p>{{n(data.pending)}} sessions still in progress</p></div></div>
<SankeyChart v-if="data.entries" :report="data"/><EmptyState v-else title="No complete session data for this selection" description="Check the entry action, filters, session mode and retained history." icon="i-tabler-route" :actions="[]"/>
<UCard class="mt-5" :ui="{body:'p-0 sm:p-0'}"><template #header><h2 class="text-sm font-medium">{{isFunnel?'Step results':'Measured transitions'}}</h2></template><UTable v-if="isFunnel" :data="data.steps" :columns="[{accessorKey:'label',header:'Step'},{id:'bar',header:'',meta:{class:{th:'w-[34%]',td:'w-[34%]'}}},{accessorKey:'count',header:'Sessions'},{accessorKey:'rate',header:'Progression %'},{accessorKey:'abandoned',header:'Abandoned'},{accessorKey:'pending',header:'In progress'}]"><template #label-cell="{row}"><span class="step-cell"><span class="step-n">{{row.index+1}}</span>{{row.original.label}}</span></template><template #bar-cell="{row}"><span class="share-bar" aria-hidden="true"><i :style="{width:(data.steps[0]?.count?row.original.count/data.steps[0].count*100:0)+'%'}"/></span></template></UTable><UTable v-else :data="transitions" :columns="[{accessorKey:'source',header:'From'},{accessorKey:'target',header:'To'},{accessorKey:'sessions',header:'Sessions'}]"/></UCard><p class="text-xs text-muted mt-4">Updated {{status.updated_at}} UTC · {{data.coverage.message}}</p></template>
</template>
