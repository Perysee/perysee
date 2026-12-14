<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import {useForm} from '@inertiajs/vue3';
const props=defineProps(['initial','steps','url','editing']);
const emit=defineEmits(['saved']);
const form=useForm({name:props.initial?.name || '',steps:props.steps?.map(step=>({match:'exact',...step})) || [{type:'path',match:'exact',value:'/',label:''},{type:'event',match:'exact',value:'signup',label:''}]});
// An event step is always exact; a path step sends its comparison (exact, prefix or wildcard).
const submit=()=>form.transform((data)=>({...data,steps:data.steps.map(step=>({...step,match:step.type==='path'?step.match:'exact'}))}))[props.editing?'put':'post'](props.url,{preserveScroll:true,onSuccess:()=>emit('saved')});
const matches=[{value:'exact',label:'Exactly'},{value:'prefix',label:'Starts with'},{value:'wildcard',label:'Matches'}];
const placeholders={exact:'/pricing',prefix:'/blog/',wildcard:'/products/*'};
const valueLabels={exact:'exact path',prefix:'path prefix',wildcard:'path pattern'};
</script>
<template>
<UForm :state="form" class="space-y-5" @submit="submit"><UFormField label="Funnel name" :error="form.errors.name"><UInput v-model="form.name" maxlength="120" class="w-full" required/></UFormField>
 <p class="text-xs text-muted">2–8 ordered steps, within the same session. Intermediate actions are allowed.</p>
 <div v-for="(step,index) in form.steps" :key="index" class="border border-default rounded-md p-4 space-y-3"><div class="flex justify-between items-center"><p class="text-xs text-muted">Step {{index+1}}</p><div class="flex gap-1"><UButton icon="i-tabler-arrow-up" :disabled="index===0" :aria-label="'Move step '+(index+1)+' up'" variant="ghost" color="neutral" @click="[form.steps[index-1],form.steps[index]]=[form.steps[index],form.steps[index-1]]"/><UButton icon="i-tabler-trash" :disabled="form.steps.length<=2" :aria-label="'Remove step '+(index+1)" variant="ghost" color="neutral" @click="form.steps.splice(index,1)"/></div></div><div class="grid gap-3" :class="step.type==='path'?'sm:grid-cols-3':'sm:grid-cols-2'"><USelect v-model="step.type" :items="[{value:'path',label:'Page path'},{value:'event',label:'Named event'}]" :aria-label="'Step '+(index+1)+' type'"/><USelect v-if="step.type==='path'" v-model="step.match" :items="matches" :aria-label="'Step '+(index+1)+' comparison'"/><UInput v-model="step.value" :placeholder="step.type==='path'?placeholders[step.match]:'signup'" :aria-label="'Step '+(index+1)+' '+(step.type==='path'?valueLabels[step.match]:'event name')" maxlength="512" required/></div><p v-if="step.type==='path' && step.match==='wildcard'" class="text-xs text-muted">Each * stands for one path segment or more: /products/* counts /products/shoes, not /products/.</p><UInput v-model="step.label" placeholder="Display label (optional)" :aria-label="'Step '+(index+1)+' label'" class="w-full"/><p v-for="(message,key) in Object.fromEntries(Object.entries(form.errors).filter(([key])=>key.startsWith('steps.'+index)))" :key="key" class="text-xs text-error" role="alert">{{message}}</p></div>
 <p v-if="form.errors.steps" role="alert" class="text-sm text-error">{{form.errors.steps}}</p><div class="flex gap-3"><UButton label="Add step" icon="i-tabler-plus" color="neutral" variant="outline" :disabled="form.steps.length>=8" @click="form.steps.push({type:'path',match:'exact',value:'',label:''})"/><UButton type="submit" :label="editing?'Save new version':'Create funnel'" :loading="form.processing"/></div>
</UForm>
</template>
