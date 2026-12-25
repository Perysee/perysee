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
import { signedPercent } from "../../format.mjs";

// A change between two periods: green up, red down, and always its sign, so the colour is never the only signal.
const props = defineProps({ value: { type: Number, default: null }, inverse: Boolean });
const text = computed(() => signedPercent(props.value));
</script>
<template>
    <span v-if="text" class="delta" :class="value === 0 || value === null ? '' : value > 0 !== inverse ? 'is-up' : 'is-down'">{{ text }}</span>
</template>
