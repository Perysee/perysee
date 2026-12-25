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
import SectionTitle from "./ui/SectionTitle.vue";
import StepChart from "./ui/StepChart.vue";

// The curve of a daily count in the sheet of a report, with the period before as a ghost line.
const props = defineProps({
    title: { type: String, required: true },
    series: { type: Array, required: true },
    previous: { type: Array, default: null },
    unit: { type: String, required: true },
    singular: { type: String, required: true },
});
const dates = computed(() => props.series.map((point) => point.date));
const values = computed(() => props.series.map((point) => point.count));
</script>
<template>
    <section class="sect" :aria-label="title">
        <SectionTitle :title="title" />
        <StepChart :dates="dates" :values="values" :previous="previous" :unit="unit" :singular="singular" :label="title" />
    </section>
</template>
