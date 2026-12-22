<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
// "Worth knowing": one sentence the data supports, on a card that stays dark in both themes. The server decides the
// rule and writes the text; this card only shows it, and the slot holds the small chart that proves it.
defineProps({
    title: { type: String, required: true },
    body: { type: String, default: "" },
    action: { type: Object, default: null },
    legend: { type: Array, default: () => [] },
});
</script>
<template>
    <section class="worth" aria-labelledby="worth-title">
        <div class="worth-kicker"><i aria-hidden="true" />Worth knowing</div>
        <h2 id="worth-title">{{ title }}</h2>
        <p v-if="body">{{ body }}</p>
        <slot />
        <div v-if="legend.length" class="worth-legend">
            <span v-for="item in legend" :key="item.label"><i :style="{ background: item.color }" />{{ item.label }}</span>
        </div>
        <a v-if="action" :href="action.href" class="worth-action" @click="action.onClick && action.onClick($event)">{{ action.label }}<span aria-hidden="true">→</span></a>
    </section>
</template>
