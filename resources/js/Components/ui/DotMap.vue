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
import { tintPaths } from "../../charts/dot-map.mjs";

// The world as small squares, one per ten degrees of land, tinted by the views of each country on a six-step ramp.
const props = defineProps({ rows: { type: Array, required: true }, label: { type: String, default: "World map of the views by country" } });
const paths = computed(() => tintPaths(props.rows));
</script>
<template>
    <div class="dotmap">
        <svg viewBox="0 0 1200 470" preserveAspectRatio="xMidYMid meet" role="img" :aria-label="label" width="100%">
            <path v-for="(d, level) in paths" :key="level" :d="d" :class="`m${level}`" />
        </svg>
        <div class="dotmap-legend">Fewer<i v-for="level in 5" :key="level" :class="`m${level}`" />More</div>
    </div>
</template>
