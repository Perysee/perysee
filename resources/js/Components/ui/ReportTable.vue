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

// The table of the reports: UTable with the lines and sizes of a report. A column takes `num` (right aligned),
// `plain` (a second figure, not in bold) or `class` for both its heading and its cells.
const props = defineProps({ columns: { type: Array, required: true }, rows: { type: Array, required: true }, dense: Boolean, tall: Boolean });
const resolved = computed(() =>
    props.columns.map(({ num, plain, class: extra = "", td = "", ...column }) => ({
        ...column,
        meta: {
            class: {
                th: [num ? "text-end" : "", extra].join(" "),
                td: [num ? "text-end tabular-nums" : "", num && !plain && !props.dense ? "font-semibold" : "", extra, td].join(" "),
            },
        },
    })),
);
const ui = computed(() => ({
    root: "relative overflow-x-auto",
    th: `px-0 pe-3 last:pe-0 pt-2 pb-2.5 font-normal text-muted ${props.dense ? "text-[13px]" : "text-xs"}`,
    td: `px-0 pe-3 last:pe-0 text-default whitespace-normal ${props.dense ? "py-2.5 text-[13px]" : props.tall ? "h-[62px] py-0 text-sm" : "h-[46px] py-0 text-sm"}`,
    separator: "bg-(--ui-border-muted)",
    tbody: "divide-(--ui-border-muted)",
}));
</script>
<template>
    <UTable :data="rows" :columns="resolved" :ui="ui" :class="{ 'wide-table': columns.length > 3 }">
        <template v-for="(_, name) in $slots" :key="name" #[name]="scope"><slot :name="name" v-bind="scope ?? {}" /></template>
    </UTable>
</template>
