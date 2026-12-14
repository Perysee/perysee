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
import { usePage } from "@inertiajs/vue3";
import { askFrom, askState } from "../ask.mjs";
// A small "Ask" button in the head of a report tile, when a module active on the site answers questions (the
// assistant): it asks the question of the tile with the site and the period on screen.
const props = defineProps({ card: { type: String, required: true }, question: { type: String, required: true }, site: { type: Number, required: true }, period: { type: Object, required: true } });
const page = usePage();
const shown = computed(() => askState.module !== null && (page.props?.modules?.active ?? []).includes(askState.module));
const ask = () => askFrom(props.question, { site: props.site, card: props.card, from: props.period.from, to: props.period.to });
</script>
<template>
    <UButton v-if="shown" size="xs" color="neutral" variant="ghost" icon="i-tabler-message-circle-question" class="ask-tile" :title="question" :aria-label="`Ask about the ${card}: ${question}`" @click.stop.prevent="ask" />
</template>
<style scoped>
.ask-tile { margin-block: -6px; color: var(--ui-text-dimmed); }
.ask-tile:hover { color: var(--ui-primary); }
</style>
