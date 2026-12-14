<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { onBeforeUnmount, onMounted } from "vue";
import { answerConfirm, confirmState } from "../confirm.mjs";

onMounted(() => (confirmState.mounted = true));
onBeforeUnmount(() => {
    answerConfirm(false);
    confirmState.mounted = false;
});
</script>
<template>
    <UModal :open="confirmState.open" :title="confirmState.title" :description="confirmState.description || undefined" @update:open="(open) => !open && answerConfirm(false)">
        <template #footer>
            <div class="flex w-full justify-end gap-2">
                <UButton label="Cancel" color="neutral" variant="ghost" @click="answerConfirm(false)" />
                <UButton :label="confirmState.confirmLabel" :color="confirmState.danger ? 'error' : 'primary'" data-confirm @click="answerConfirm(true)" />
            </div>
        </template>
    </UModal>
</template>
