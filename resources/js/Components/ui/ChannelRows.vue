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
import { count } from "../../format.mjs";
import { stepArea, stepPath } from "../../charts/steps.mjs";
import Delta from "./Delta.vue";

// The big rows of the channels: the name and its share, a staircase over the period on the scale of all the rows,
// the figure and its change. The row leads to the report filtered on it.
const props = defineProps({ channels: { type: Array, required: true }, hrefOf: { type: Function, default: null } });
const W = 600;
const H = 64;
const peak = computed(() => Math.max(1, ...props.channels.flatMap((channel) => channel.series.map((point) => point.count))));
const box = computed(() => ({ x: 0, y: 4, width: W, height: H - 4, max: peak.value }));
const rows = computed(() =>
    props.channels.map((channel) => {
        const values = channel.series.map((point) => point.count);
        return { ...channel, area: stepArea(values, box.value), line: stepPath(values, box.value) };
    }),
);
</script>
<template>
    <ul class="chan-big">
        <li v-for="channel in rows" :key="channel.key">
            <component :is="hrefOf ? 'a' : 'div'" class="cb-row" :href="hrefOf ? hrefOf(channel) : undefined">
                <span class="cb-name"><b>{{ channel.label }}</b><small>{{ channel.share }}&nbsp;% of views</small></span>
                <svg :viewBox="`0 0 ${W} ${H}`" preserveAspectRatio="none" role="img" :aria-label="`${channel.label}, day by day`">
                    <path :d="channel.area" class="cb-area" />
                    <path :d="channel.line" class="cb-line" vector-effect="non-scaling-stroke" />
                </svg>
                <b class="cb-value">{{ count(channel.count) }}</b>
                <span class="cb-change"><Delta :value="channel.change ?? null" /></span>
            </component>
        </li>
    </ul>
</template>
