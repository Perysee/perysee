<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
defineProps({ item: { type: Object, required: true } });
</script>
<template>
    <span v-if="item.flag" class="nav-flag"
        ><em aria-hidden="true">{{ item.flag }}</em><span class="sr-only">{{ item.flagLabel }}</span></span
    >
</template>
