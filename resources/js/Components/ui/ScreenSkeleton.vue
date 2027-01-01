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
import ReportFrame from "./ReportFrame.vue";
import SectionTitle from "./SectionTitle.vue";

// What a report looks like while its data is on the way: the header stays, the figures are grey bars, the chart a
// grey staircase. Nothing here is a number, so nothing can be mistaken for data.
const props = defineProps({ title: { type: String, default: "Home" }, period: { type: Object, default: null }, today: { type: String, default: undefined }, siteLinks: { type: Object, default: null } });
const heights = [18, 24, 24, 30, 36, 30, 30, 42, 36, 48, 42, 42, 54, 48, 60];
const stair = computed(() => heights.map((h, i) => `${i === 0 ? "M" : "L"}${(i / heights.length) * 100} ${100 - h}H${((i + 1) / heights.length) * 100}`).join("") + "V100H0Z");
</script>
<template>
    <ReportFrame v-if="period && siteLinks" :title="title" :period="period" :today="today" :site-links="siteLinks" :filter="false" :exportable="false">
        <template #main>
            <div aria-busy="true" aria-live="polite">
                <span class="sr-only">Loading</span>
                <div class="grid grid-cols-4 border-b border-default">
                    <div v-for="i in 4" :key="i" class="px-6 py-5.5 border-e border-default">
                        <USkeleton class="h-2.5 w-2/5 bg-(--soft) motion-reduce:animate-none" />
                        <USkeleton class="mt-3 h-5.5 w-[52%] bg-(--soft) motion-reduce:animate-none" />
                    </div>
                </div>
                <section class="sect"><SectionTitle title="Pageviews per day" meta="loading" /><svg class="block w-full h-70 mt-6 fill-(--soft) animate-pulse motion-reduce:animate-none" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path :d="stair" /></svg></section>
                <section class="sect"><SectionTitle title="Where they are" meta="loading" /><USkeleton class="mt-4 h-65 bg-(--soft) motion-reduce:animate-none" /></section>
            </div>
        </template>
        <template #side>
            <section class="sect is-first"><USkeleton class="h-50 bg-(--soft) motion-reduce:animate-none" /></section>
            <section v-for="name in ['Sources', 'Pages']" :key="name" class="sect"><SectionTitle :title="name" /><USkeleton v-for="w in [78, 60, 68, 46, 52, 36]" :key="w" class="my-5.5 h-2.5 bg-(--soft) motion-reduce:animate-none" :style="{ width: `${w}%` }" /></section>
        </template>
    </ReportFrame>
</template>
