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
// Péry, the glass cat of Perysee: only where there is nothing to read yet, or something to celebrate, never beside
// figures. Like the Perysee mark, he belongs to the stock identity: a white label never shows him, and gets the slot.
// One transparent loop per pose in public/pery, with a still for who asks for less motion (or for `still`). Up to 48
// pixels, a drawing of his own with larger eyes: awake, thinking, reading and answering have it.
// `poses` lets a module ask for a drawing only a recent Core has.
defineOptions({ poses: ["awake", "listening", "thinking", "reading", "answering", "asleep", "happy", "surprised"] });
const props = defineProps({ pose: { type: String, required: true }, size: { type: Number, default: 96 }, still: { type: Boolean, default: false } });
const page = usePage();
const stock = computed(() => {
    const branding = page.props.branding;

    return !branding || (branding.name === "Perysee" && !branding.logo);
});
const file = computed(() => `/pery/${props.pose}${props.size <= 48 ? "-small" : ""}`);
</script>
<template>
    <picture v-if="stock" class="pery" aria-hidden="true">
        <source v-if="!still" media="(prefers-reduced-motion: reduce)" :srcset="`${file}-still.webp`" />
        <img :src="still ? `${file}-still.webp` : `${file}.webp`" alt="" :width="size" :height="size" decoding="async" />
    </picture>
    <slot v-else />
</template>
