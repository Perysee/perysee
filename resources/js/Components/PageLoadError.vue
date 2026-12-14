<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { usePage } from "@inertiajs/vue3";
import { onMounted } from "vue";
import { reportScreenError } from "../page-errors.mjs";
// Shown in place of a screen that could not load or render: never a blank workspace. The error itself is shown in
// small type and written to the log of the instance, so a member can tell it and an administrator find it.
const props = defineProps({
    title: { type: String, default: "This page could not load" },
    description: {
        type: String,
        default: "Reload the page. If it happens again, tell an administrator of this instance: the error below is also in its log.",
    },
    error: { type: [Object, String], default: null },
});
const detail = props.error ? `${props.error.name ?? "Error"}: ${props.error.message ?? props.error}`.slice(0, 300) : "";
const reload = () => window.location.reload();
onMounted(() => {
    // The screens loaded on demand land here directly, without the error hook of the workspace.
    if (props.error) {
        const page = usePage();
        reportScreenError(props.error, page.props?.screen, page.props?.links?.["client-errors"]);
    }
});
</script>
<template>
    <UEmpty
        role="alert"
        :title="title"
        :description="description"
        icon="i-tabler-alert-triangle"
        variant="soft"
        :actions="[{ label: 'Reload', icon: 'i-tabler-refresh', color: 'neutral', variant: 'outline', onClick: reload }]"
        class="brand-panel py-10"
    >
        <template v-if="detail" #footer>
            <p class="font-mono text-xs text-dimmed break-all">{{ detail }}</p>
        </template>
    </UEmpty>
</template>
