<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import SectionTitle from "./SectionTitle.vue";

// One group of settings: what it is on the left, its fields on the right.
defineProps({ title: { type: String, required: true }, description: { type: String, default: "" } });
const ui = {
    root: "rounded-none border-b border-default",
    container: "grid grid-cols-1 gap-4 px-6 py-8 sm:p-0 sm:px-6 sm:py-8 min-[901px]:grid-cols-[minmax(180px,320px)_minmax(0,640px)] min-[901px]:gap-x-16 min-[901px]:gap-y-6",
};
</script>
<template>
    <UPageCard as="section" variant="naked" :ui="ui">
        <div>
            <SectionTitle :title="title" />
            <p v-if="description" class="mt-1.5 text-sm/normal text-muted">{{ description }}</p>
        </div>
        <div class="set-fields grid content-start gap-5"><slot /></div>
    </UPageCard>
</template>
