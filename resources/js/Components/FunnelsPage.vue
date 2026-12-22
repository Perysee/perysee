<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, ref } from "vue";
import { usePage } from "@inertiajs/vue3";
import { queryUrl, reportFilters } from "../interface-query.mjs";
import ReportFrame from "./ui/ReportFrame.vue";
import SectionTitle from "./ui/SectionTitle.vue";
import FunnelEditor from "./FunnelEditor.vue";

const props = defineProps(["website", "funnels", "can", "createUrl", "siteLinks", "period", "today", "prefill"]);
const page = usePage();
// A funnel suggested by a journey opens the form with its steps already in.
const creating = ref(!!props.prefill);
const active = computed(() => props.funnels.filter((funnel) => !funnel.archived_at));
const archived = computed(() => props.funnels.filter((funnel) => funnel.archived_at));
const href = (funnel) => queryUrl(funnel.url, { ...reportFilters(page.url), from: props.period.from, to: props.period.to });
const canCreate = computed(() => props.can?.manageMeasurement);
</script>
<template>
    <ReportFrame title="Funnels" :period="period" :today="today" :site-links="siteLinks" :filter="false" :exportable="false" detail="progress through pages and actions within a session">
        <template #main>
            <div v-if="website.tracking_mode !== 'sessions'" class="notice" role="status"><b>Session measurement required.</b> Pageviews without an identifier cannot connect actions into a journey. Enable sessions after assessing consent requirements.</div>
            <section class="sect is-first" aria-label="Your funnels">
                <SectionTitle title="Your funnels" :meta="`${active.length} active`" />
                <ul v-if="active.length" class="goal-rows">
                    <li v-for="funnel in active" :key="funnel.id">
                        <a class="fn-row" :href="href(funnel)"><span class="gr-name"><b>{{ funnel.name }}</b><small>Version {{ funnel.current_version }}</small></span><span class="fn-open">Open funnel</span></a>
                    </li>
                </ul>
                <div v-else class="fn-empty">
                    <h3>Your first funnel</h3>
                    <p>Start with a landing page, a pricing page and a successful signup event.</p>
                    <button v-if="canCreate" type="button" class="btn-solid" @click="creating = true">Create funnel</button>
                </div>
            </section>
            <section v-if="archived.length" class="sect is-last" aria-label="Archived">
                <SectionTitle title="Archived" :meta="`${archived.length}`" />
                <ul class="goal-rows is-dim"><li v-for="funnel in archived" :key="funnel.id"><a class="fn-row is-archived" :href="href(funnel)"><span class="gr-name"><b>{{ funnel.name }}</b><small>Version {{ funnel.current_version }}</small></span></a></li></ul>
            </section>
        </template>
        <template #side>
            <section v-if="canCreate" class="sect is-first" aria-label="New funnel">
                <SectionTitle title="New funnel" />
                <button v-if="!creating" type="button" class="btn-line" @click="creating = true">Create funnel</button>
                <FunnelEditor v-else :initial="prefill" :steps="prefill?.steps" :url="createUrl" @saved="creating = false" />
            </section>
        </template>
    </ReportFrame>
</template>
