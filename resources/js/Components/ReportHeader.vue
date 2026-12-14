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

// One row with the title and every control of the report, then the facts about the data as separate items.
const props = defineProps({
    title: { type: String, required: true },
    demo: { type: Boolean, default: false },
    meta: { type: Array, default: () => [] },
});
const items = computed(() => props.meta.filter(Boolean));
</script>
<template>
    <header class="report-head">
        <div class="report-head-row">
            <h1>{{ title }}</h1>
            <div class="report-head-actions"><slot /></div>
        </div>
        <p class="report-head-meta">
            <UBadge
                v-if="demo"
                label="Demonstration data"
                color="warning"
                variant="subtle"
                size="sm"
                title="Synthetic events, not real visits"
            />
            <span v-for="item in items" :key="item">{{ item }}</span>
            <slot name="meta" />
        </p>
        <p v-if="$slots.summary" class="report-summary"><slot name="summary" /></p>
        <slot name="below" />
    </header>
</template>
