<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, useSlots } from "vue";

// The heading of a settings or management page: UPageHeader on one line, the actions at the end of it.
const slots = useSlots();
// The actions stand beside the title and its description when there is room, below them on a phone.
const ui = computed(() => ({
    root: "relative border-b-0 py-0",
    headline: "w-full mb-1",
    container: "grid w-full grid-cols-1 items-center gap-x-6 gap-y-0.5 sm:grid-cols-[minmax(0,1fr)_auto]",
    wrapper: "contents",
    title: "order-1 sm:col-start-1",
    description: "order-2 mt-0 min-w-0 text-muted text-[14px]! leading-[1.45]! sm:col-start-1",
    links: `order-3 max-sm:mt-2.5 justify-self-start self-center flex flex-wrap items-center gap-2 sm:col-start-2 sm:row-start-1 sm:justify-self-end ${slots.description ? "sm:row-span-2" : ""}`,
}));
</script>
<template>
    <UPageHeader class="page-heading" :ui="ui">
        <template v-if="$slots.back" #headline><slot name="back" /></template>
        <template #title><slot name="title" /></template>
        <template v-if="$slots.description" #description><slot name="description" /></template>
        <template v-if="$slots.actions" #links><slot name="actions" /></template>
    </UPageHeader>
</template>
