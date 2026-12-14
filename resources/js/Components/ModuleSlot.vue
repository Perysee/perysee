<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script>
export default { inheritAttrs: false };
</script>
<script setup>
import { computed, useAttrs } from "vue";
import { moduleHost } from "../module-runtime.js";
import ModuleSlotBoundary from "./ModuleSlotBoundary.vue";
const props = defineProps({ name: { type: String, required: true } });
const attrs = useAttrs();
// Only components of modules that are active on this page appear: a module limited to some sites vanishes elsewhere.
const components = computed(() => moduleHost.visibleSlot(props.name, attrs.modules?.active ?? []));
</script>
<template>
    <ModuleSlotBoundary v-for="(component, index) in components" :key="`${name}:${index}`">
        <component :is="component" v-bind="$attrs" />
    </ModuleSlotBoundary>
</template>
