<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { PERIODS } from "../../shell-nav.mjs";

// 24H · 7D · 30D · 12M. A custom range reads as no button pressed and is written in the subtitle.
defineProps({ active: { type: String, default: null } });
defineEmits(["pick"]);
</script>
<template>
    <div class="seg" role="group" aria-label="Period">
        <button v-for="item in PERIODS" :key="item.key" type="button" :class="{ 'is-on': active === item.key }" :aria-pressed="active === item.key" @click="$emit('pick', item.key)">{{ item.label }}</button>
    </div>
</template>
