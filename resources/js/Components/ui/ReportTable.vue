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
    root: "report-table relative overflow-x-auto",
    th: "p-0 pt-2 pb-2.5 text-xs leading-[1.45] whitespace-normal font-normal text-(--dim)",
    td: `border-t border-(--line) p-0 text-default whitespace-normal text-[13px] leading-[1.45] ${props.dense ? "py-2.5" : props.tall ? "h-[62px]" : "h-[46px]"}`,
    // The line of a report sits above each row, the first one included.
    thead: "[&>tr]:after:hidden",
    tbody: "divide-y-0",
}));
</script>
<template>
    <UTable :data="rows" :columns="resolved" :ui="ui">
        <template v-for="(_, name) in $slots" :key="name" #[name]="scope"><slot :name="name" v-bind="scope ?? {}" /></template>
    </UTable>
</template>
