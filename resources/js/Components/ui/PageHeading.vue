<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
// The heading of a settings or management page: UPageHeader on one line, the actions at the end of it.
const ui = {
    root: "relative border-b-0 py-0",
    headline: "w-full mb-1",
    container: "flex flex-wrap items-baseline gap-x-3.5 gap-y-0.5 w-full",
    wrapper: "contents",
    title: "order-1",
    description: "order-2 min-w-0 grow basis-80 text-sm/[1.45] text-muted",
    links: "order-3 ms-auto self-center flex flex-wrap items-center gap-2",
};
</script>
<template>
    <UPageHeader class="page-heading" :ui="ui">
        <template v-if="$slots.back" #headline><slot name="back" /></template>
        <template #title><slot name="title" /></template>
        <template v-if="$slots.description" #description><slot name="description" /></template>
        <template v-if="$slots.actions" #links><slot name="actions" /></template>
    </UPageHeader>
</template>
