<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import SectionTitle from "./SectionTitle.vue";

// One group of settings: what it is on the left, its fields on the right.
defineProps({ title: { type: String, required: true }, description: { type: String, default: "" } });
</script>
<template>
    <section class="set-section">
        <div class="set-intro">
            <SectionTitle :title="title" />
            <p v-if="description">{{ description }}</p>
        </div>
        <div class="set-fields"><slot /></div>
    </section>
</template>
