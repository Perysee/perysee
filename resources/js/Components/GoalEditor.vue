<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import {ref,watch,onBeforeUnmount} from 'vue';
import {useForm} from '@inertiajs/vue3';
import {queryUrl} from '../interface-query.mjs';
const props=defineProps(['initial','url','editing','previewUrl']);
const emit=defineEmits(['saved']);
const form=useForm({name:props.initial?.name || '',type:props.initial?.type || 'event',match:props.initial?.match || props.initial?.match_mode || 'exact',value:props.initial?.value || '',threshold:props.initial?.threshold || 1});
const submit=()=>form.transform((data)=>({...data,match:data.type==='path'?data.match:'exact'}))[props.editing?'put':'post'](props.url,{preserveScroll:true,onSuccess:()=>emit('saved')});
const matches=[{value:'exact',label:'Exactly'},{value:'prefix',label:'Starts with'},{value:'wildcard',label:'Matches'}];
const valueLabel={exact:'Page path',prefix:'Path starts with',wildcard:'Path pattern'};
const placeholders={exact:'/thanks',prefix:'/thanks/',wildcard:'/products/*'};
// The five most viewed paths of the last 30 days that the definition would count, while it is typed.
const preview=ref(null);
let timer=null;let controller=null;
const load=async()=>{
 controller?.abort();controller=new AbortController();
 try{const response=await fetch(queryUrl(props.previewUrl,{match:form.match,value:form.value}),{signal:controller.signal,headers:{Accept:'application/json'}});preview.value=response.ok?(await response.json()).data:null;}
 catch(error){if(error?.name!=='AbortError')preview.value=null;}
};
watch(()=>[form.type,form.match,form.value],()=>{
 clearTimeout(timer);
 if(!props.previewUrl || form.type!=='path' || !form.value.startsWith('/')){controller?.abort();preview.value=null;return;}
 timer=setTimeout(load,300);
},{immediate:true});
onBeforeUnmount(()=>{clearTimeout(timer);controller?.abort();});
</script>
<template>
<UForm :state="form" class="space-y-5" @submit="submit">
 <UFormField label="Goal name" :error="form.errors.name"><UInput v-model="form.name" maxlength="120" class="w-full" required/></UFormField>
 <div class="grid gap-3" :class="form.type==='path'?'sm:grid-cols-3':'sm:grid-cols-2'">
  <UFormField label="Goal type" :error="form.errors.type"><USelect v-model="form.type" :items="[{value:'event',label:'Named event'},{value:'path',label:'Page path'}]" class="w-full"/></UFormField>
  <UFormField v-if="form.type==='path'" label="Comparison" :error="form.errors.match"><USelect v-model="form.match" :items="matches" class="w-full"/></UFormField>
  <UFormField :label="form.type==='event'?'Event name':valueLabel[form.match]" :error="form.errors.value"><UInput v-model="form.value" :placeholder="form.type==='event'?'signup':placeholders[form.match]" maxlength="512" class="w-full" required/></UFormField>
 </div>
 <p v-if="form.type==='path' && form.match==='wildcard'" class="text-xs text-muted">Each * stands for one path segment or more: /products/* counts /products/shoes and /products/men/shoes, not /products/.</p>
 <p v-else-if="form.type==='path' && form.match==='prefix'" class="text-xs text-muted">Counts every path that begins with these characters: /blog also counts /blogroll; write /blog/ to keep to the articles.</p>
 <div v-if="form.type==='path' && preview" class="text-xs" aria-live="polite">
  <p class="text-muted mb-1">{{ preview.length ? 'Most viewed matching pages, last 30 days' : 'No page of the last 30 days matches yet.' }}</p>
  <ul v-if="preview.length" class="space-y-0.5"><li v-for="row in preview" :key="row.path" class="flex justify-between gap-3 font-mono"><span class="truncate">{{ row.path }}</span><span class="text-muted tabular-nums">{{ row.pageviews.toLocaleString() }}</span></li></ul>
 </div>
 <UFormField label="Reached on the Nth matching hit of a session" description="1 converts on the first hit. A session converts once per goal." :error="form.errors.threshold"><UInput v-model.number="form.threshold" type="number" min="1" max="1000" class="w-32" required/></UFormField>
 <p v-if="editing" class="text-xs text-muted">Saving creates a new version. Past events still retained are counted again for it; earlier versions keep their figures.</p>
 <UButton type="submit" :label="editing?'Save new version':'Create goal'" :loading="form.processing"/>
</UForm>
</template>
