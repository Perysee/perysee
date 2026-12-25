<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { Link } from "@inertiajs/vue3";
import { computed } from "vue";
import Delta from "./Delta.vue";

// The strip of figures at the head of a report. The first is the one the chart below draws (marked with a dot);
// the others are on the soft background and can be chosen.
const props = defineProps({
    items: { type: Array, required: true },
    // item: { key, label, value (already written), change?, href?, note?, active? }
});
defineEmits(["pick"]);
const columns = computed(() => ({ gridTemplateColumns: `repeat(${props.items.length}, minmax(0, 1fr))` }));
</script>
<template>
    <div class="strip" :style="columns">
        <component
            :is="item.href ? Link : item.selectable ? 'button' : 'div'"
            v-for="item in items"
            :key="item.key"
            class="strip-cell"
            :class="{ 'is-active': item.active }"
            :href="item.href"
            :type="item.selectable ? 'button' : undefined"
            :aria-pressed="item.selectable ? !!item.active : undefined"
            :aria-current="item.href && item.active ? 'true' : undefined"
            @click="item.selectable && $emit('pick', item.key)"
        >
            <span class="strip-label">{{ item.label }}<i v-if="item.active" aria-hidden="true" /></span>
            <span class="strip-figure">
                <b>{{ item.value }}</b>
                <Delta :value="item.change ?? null" :inverse="item.inverse" />
            </span>
            <small v-if="item.note">{{ item.note }}</small>
        </component>
    </div>
</template>
