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
const props = defineProps({ count: Number, total: Number });
const share = computed(() =>
    props.total > 0
        ? Math.max(0, Math.min(100, (props.count * 100) / props.total))
        : 0,
);
</script>
<template>
    <span class="share-value"
        >{{ share > 0 && share < 0.1 ? "<0.1" : share.toFixed(1) }}%</span
    >
</template>
