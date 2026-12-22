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
import { percent } from "../../format.mjs";
import Delta from "./Delta.vue";
import Sparkline from "./Sparkline.vue";

// The channels of a site: one bar cut in shares, then a row each with its line over the period.
const props = defineProps({ channels: { type: Array, required: true }, tones: { type: Array, default: () => ["m5", "m4", "m3", "m2", "m1", "ghost"] } });
const shown = computed(() => props.channels.filter((channel) => channel.count > 0));
const peak = computed(() => Math.max(1, ...shown.value.flatMap((channel) => channel.series.map((point) => point.count))));
const tone = (index) => props.tones[Math.min(index, props.tones.length - 1)];
</script>
<template>
    <div v-if="shown.length">
        <div class="chan-bar" aria-hidden="true"><span v-for="(channel, index) in shown" :key="channel.key" :class="`t-${tone(index)}`" :style="{ flex: channel.count }" /></div>
        <ul class="chan-rows">
            <li v-for="(channel, index) in shown" :key="channel.key">
                <i :class="`t-${tone(index)}`" />
                <span class="chan-name">{{ channel.label }}</span>
                <Sparkline :values="channel.series.map((point) => point.count)" :max="peak" :label="`${channel.label}, day by day`" />
                <b>{{ percent(channel.share) }}</b>
                <span class="chan-change"><Delta :value="channel.change ?? null" /></span>
            </li>
        </ul>
    </div>
    <p v-else class="rank-empty">No source measured in this period.</p>
</template>
