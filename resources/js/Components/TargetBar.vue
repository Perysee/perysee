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
import { count } from "../format.mjs";

// A monthly target: what is done, a mark where an even pace would be today, and where this pace ends.
const props = defineProps({ target: { type: Object, required: true } });
const share = (value) => `${Math.min(100, (value / props.target.monthly) * 100)}%`;
const gap = computed(() => props.target.done - props.target.expected);
</script>
<template>
    <div class="space-y-1.5">
        <p class="flex flex-wrap justify-between gap-x-3 text-sm">
            <span><b class="tabular-nums">{{ count(target.done) }}</b> of {{ count(target.monthly) }} in {{ target.month }}</span>
            <span class="text-muted">{{ gap >= 0 ? `${count(gap)} ahead of pace` : `${count(-gap)} behind pace` }}, ends near {{ count(target.projected) }}</span>
        </p>
        <div class="relative h-1.5 rounded-full bg-accented/60" role="meter" :aria-valuenow="target.done" aria-valuemin="0" :aria-valuemax="target.monthly" :aria-label="`Target of ${target.month}`">
            <div class="h-1.5 rounded-full bg-primary" :style="{ width: share(target.done) }" />
            <span class="absolute -top-0.5 h-2.5 w-px bg-inverted" :style="{ left: share(target.expected) }" aria-hidden="true" />
        </div>
    </div>
</template>
