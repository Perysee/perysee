<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { onErrorCaptured, ref } from "vue";
const failed = ref(false);
onErrorCaptured((error) => {
    console.error("A module component failed to render.", error);
    failed.value = true;
    return false;
});
</script>
<template>
    <UAlert
        v-if="failed"
        color="warning"
        variant="soft"
        icon="i-tabler-puzzle-off"
        title="A module section could not be displayed"
        description="Another module component failed. The rest of this page is unaffected."
        class="mt-6"
    />
    <slot v-else />
</template>
