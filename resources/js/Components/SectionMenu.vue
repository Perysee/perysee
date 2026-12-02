<script setup>
import { computed } from "vue";
import { menuUi } from "../menu-ui.mjs";
import NavFlag from "./NavFlag.vue";
const props = defineProps({
    label: { type: String, required: true },
    items: { type: Array, required: true },
    active: { type: Boolean, default: false },
    align: { type: String, default: "start" },
});
// Each entry is a link with a line saying what it leads to; the menu is the only place that line lives.
const entries = computed(() =>
    props.items.map(({ label, icon, description, to, active, flag, flagLabel, target, onSelect }) => ({
        label,
        class: active ? "is-current" : undefined,
        icon,
        description,
        to,
        active,
        flag,
        flagLabel,
        target,
        onSelect,
    })),
);
</script>
<template>
    <UDropdownMenu :items="entries" :content="{ align, sideOffset: 6 }" :ui="menuUi">
        <button type="button" class="section-link" :class="{ 'is-active': active }" :aria-current="active ? 'true' : undefined">
            <span>{{ label }}</span>
            <UIcon name="i-tabler-chevron-down" class="section-caret" aria-hidden="true" />
        </button>
        <template #item-trailing="{ item }"><NavFlag :item="item" /></template>
    </UDropdownMenu>
</template>
