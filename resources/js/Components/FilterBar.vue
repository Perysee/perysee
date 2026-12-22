<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import {computed,ref,watch,onMounted,onBeforeUnmount} from 'vue';
import {router,usePage} from '@inertiajs/vue3';
import {queryUrl,reportFilters} from '../interface-query.mjs';
import {filterLogo} from '../client-labels.mjs';
import {defineShortcuts} from '@nuxt/ui/composables';
// part: 'button' (the Filter control, for a toolbar), 'chips' (the active filters) or both when left out.
const props=defineProps(['period','siteLinks','journey','activeDimension','part']);
const showButton=computed(()=>props.part!=='chips'), showChips=computed(()=>props.part!=='button');
const page=usePage(), open=ref(false), dimension=ref('country'), search=ref(''), options=ref([]), selected=ref([]), loading=ref(false), error=ref('');
const labels={path:'Page',country:'Country',source:'Source',provider:'AI provider',campaign:'Campaign',device:'Device',device_brand:'Brand',browser:'Browser',event:'Event'};
const dimensions=computed(()=>Object.entries(labels).filter(([key])=>!props.journey || !['path','event'].includes(key)).map(([value,label])=>({value,label})));
const active=computed(()=>{
 const parsed=reportFilters(page.url), filters={...parsed.filters};
 if(parsed.value && props.activeDimension && !filters[props.activeDimension])filters[props.activeDimension]=[parsed.value];
 if(parsed.provider && !filters.provider)filters.provider=[parsed.provider];
 else if(parsed.source_group==='ai' && !filters.provider)filters.provider=['chatgpt','claude','perplexity','gemini','copilot','grok'];
 return filters;
});
const display=(key,value)=>{if(key==='country' && /^[A-Z]{2}$/.test(value)){try{return new Intl.DisplayNames(['en'],{type:'region'}).of(value)+' ('+value+')';}catch{}}if(key==='campaign'){try{const c=JSON.parse(value);return [c.campaign,c.source,c.medium].filter(Boolean).join(' / ');}catch{}}return key==='provider'?({chatgpt:'ChatGPT',claude:'Claude',perplexity:'Perplexity',gemini:'Gemini',copilot:'Copilot',grok:'Grok'}[value] || value):value;};
const logoUrl=(dimension,value)=>{const logo=filterLogo(dimension,value);return logo?`${page.props.assets.brands}/color/${logo}.svg`:null;};
const chips=computed(()=>Object.entries(active.value).flatMap(([key,values])=>values.map(value=>({key,value,label:`${labels[key] || key}: ${display(key,value)}`,logo:logoUrl(key,value)}))));
const navigate=filters=>router.get(queryUrl(page.props.currentUrl,{...reportFilters(page.url),from:props.period.from,to:props.period.to,filters,value:null,source_group:null,provider:null}),{}, {preserveScroll:true});
const remove=(key,value)=>navigate({...active.value,[key]:active.value[key].filter(item=>item!==value)});
const apply=()=>{navigate({...active.value,[dimension.value]:[...new Set(selected.value)]});open.value=false;};
defineShortcuts({'/':()=>{if(showButton.value)open.value=true;}});
const openFromPalette=()=>{open.value=true;};
onMounted(()=>{if(showButton.value)window.addEventListener('perysee:open-filter',openFromPalette);});
let controller, timer;
async function load(){
 controller?.abort();controller=new AbortController();loading.value=true;error.value='';
 try{const response=await fetch(queryUrl(props.siteLinks['filter-options'],{from:props.period.from,to:props.period.to,filters:active.value,filter_dimension:dimension.value,q:search.value}),{signal:controller.signal,headers:{Accept:'application/json'}});if(!response.ok)throw Error();options.value=(await response.json()).data;}
 catch(e){if(e.name!=='AbortError')error.value='Values could not be loaded. You can enter an exact value below.';}
 finally{loading.value=false;}
}
watch([open,dimension],()=>{if(open.value){selected.value=[...(active.value[dimension.value] || [])];search.value='';load();}});
watch(search,()=>{clearTimeout(timer);timer=setTimeout(load,250);});
onBeforeUnmount(()=>{clearTimeout(timer);controller?.abort();window.removeEventListener('perysee:open-filter',openFromPalette);});
</script>
<template>
<section v-if="showButton || (showChips && chips.length)" :aria-label="part==='button'?'Add a filter':'Report filters'" :class="part==='button'?'contents':'report-filters'">
 <UPopover v-if="showButton" v-model:open="open" :content="{align:part==='button'?'end':'start'}"><UButton label="+ Filter" color="neutral" variant="outline" size="sm" class="sheet-filter" />
 <template #content><div class="p-4 w-80 max-w-[90vw] space-y-3"><p class="font-medium text-sm">Filter measured data</p><USelect v-model="dimension" :items="dimensions" aria-label="Filter dimension" class="w-full"/><UInput v-model="search" placeholder="Find or enter an exact value" aria-label="Find filter values" class="w-full"/><p v-if="error" role="alert" class="text-xs text-warning">{{error}}</p><p v-if="loading" role="status" class="text-xs text-muted">Loading values…</p><div class="max-h-56 overflow-auto space-y-2"><label v-for="value in [...new Set([...selected,...options])]" :key="value" class="flex items-start gap-2 text-sm break-all"><input v-model="selected" type="checkbox" :value="value" class="mt-1"/><img v-if="logoUrl(dimension,value)" :src="logoUrl(dimension,value)" alt="" class="size-4 mt-0.5 shrink-0"/>{{display(dimension,value)}}</label></div><UButton v-if="search && !selected.includes(search)" :label="'Use exact value: '+search" color="neutral" variant="ghost" size="xs" @click="selected.push(search)"/><p class="text-xs text-muted">Any selected value · all different filters must match.</p><UButton label="Apply filter" :disabled="!selected.length" @click="apply"/></div></template></UPopover>
 <template v-if="showChips"><span class="fb-by">Filtered by</span><button v-for="chip in chips" :key="chip.key+chip.value" type="button" class="fchip" :title="chip.label" :aria-label="'Remove '+chip.label" @click="remove(chip.key,chip.value)"><img v-if="chip.logo" :src="chip.logo" alt="" width="14" height="14"/><span class="fchip-dim">{{chip.label.split(': ')[0]}}</span><b>{{chip.label.split(': ').slice(1).join(': ')||chip.label}}</b><svg viewBox="0 0 10 10" width="9" height="9" aria-hidden="true"><path d="M1.5 1.5l7 7M8.5 1.5l-7 7" stroke="currentColor" stroke-width="1.4" fill="none"/></svg></button>
 <button v-if="chips.length" type="button" class="fb-clear" @click="navigate({})">Clear all</button></template>
</section>
</template>
