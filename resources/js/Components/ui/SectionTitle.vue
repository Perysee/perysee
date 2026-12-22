<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
// The small mark of every section title: the step of the logo, in the accent.
defineProps({ title: { type: String, required: true }, meta: { type: String, default: "" }, level: { type: Number, default: 2 } });
</script>
<template>
    <div class="sect-title">
        <svg width="10" height="10" viewBox="0 0 10 10" aria-hidden="true"><path d="M0 0H6V4H10V10H7V7H3V10H0Z" /></svg>
        <component :is="`h${level}`">{{ title }}</component>
        <span v-if="meta || $slots.meta" class="meta"><slot name="meta">{{ meta }}</slot></span>
        <slot name="actions" />
    </div>
</template>
