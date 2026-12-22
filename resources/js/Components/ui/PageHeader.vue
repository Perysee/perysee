<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import PeriodSwitch from "./PeriodSwitch.vue";

// The header of a report inside the sheet: title and subtitle on the left, the period, the filter and the actions on the right.
defineProps({ title: { type: String, required: true }, subtitle: { type: String, default: "" }, period: { type: String, default: null }, periods: { type: Boolean, default: true } });
defineEmits(["period"]);
</script>
<template>
    <header class="sheet-head">
        <div class="titles">
            <h1>{{ title }}</h1>
            <p v-if="subtitle" class="sub">{{ subtitle }}</p>
        </div>
        <div class="actions">
            <PeriodSwitch v-if="periods" :active="period" @pick="$emit('period', $event)" />
            <slot name="actions" />
        </div>
    </header>
</template>
