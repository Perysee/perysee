<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import {ref} from 'vue';
import {usePage} from '@inertiajs/vue3';
import {queryUrl,reportFilters} from '../interface-query.mjs';
const page=usePage();
import FunnelEditor from './FunnelEditor.vue';
import ReportHeader from './ReportHeader.vue';
import EmptyState from './EmptyState.vue';
defineProps(['website','funnels','can','createUrl','siteLinks','period']);
const creating=ref(false);
</script>
<template>
<ReportHeader title="Funnels" :demo="website.is_demo" :meta="[website.domain,'Progress through pages and actions within a session']"><UButton v-if="can?.manageMeasurement" label="Create funnel" icon="i-tabler-plus" size="sm" @click="creating=!creating"/></ReportHeader>
<UAlert v-if="website.tracking_mode!=='sessions'" color="warning" variant="subtle" title="Session measurement required" description="Pageviews without an identifier cannot connect actions into a journey. Enable sessions after assessing consent requirements." class="mb-5"/>
<UCard v-if="creating && can?.manageMeasurement" class="mb-6"><FunnelEditor :url="createUrl" @saved="creating=false"/></UCard>
<div class="grid lg:grid-cols-2 gap-5"><UCard v-for="funnel in funnels" :key="funnel.id"><div class="flex justify-between gap-4 items-center"><div><h2 class="text-base font-medium">{{funnel.name}}</h2><p class="text-xs text-muted mt-2">Version {{funnel.current_version}} · {{funnel.archived_at?'Archived':'Active'}}</p></div><UButton :to="queryUrl(funnel.url,{...reportFilters(page.url),from:period.from,to:period.to})" label="Open funnel" trailing-icon="i-tabler-arrow-right" color="neutral" variant="outline"/></div></UCard></div>
<EmptyState v-if="!funnels.length && !creating" title="Your first funnel" description="Start with a landing page, a pricing page and a successful signup event." icon="i-tabler-filter" :actions="can?.manageMeasurement?[{label:'Create funnel',icon:'i-tabler-plus',onClick:()=>creating=true}]:[]"/>
</template>
