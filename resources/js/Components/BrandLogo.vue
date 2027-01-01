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
import { Link, usePage } from "@inertiajs/vue3";
import brand from "../brand-version.json";
// On a public share page there is no workspace to go back to: the brand is shown, not linked.
const props = defineProps({ link: { type: Boolean, default: true } });
const page = usePage();
const branding = computed(() => page.props.branding ?? { name: "Perysee", logo: null, logo_dark: null });
// The Perysee mark belongs to the stock identity only: a white label shows the client's name and logo, never both marks.
const renamed = computed(() => branding.value.name !== "Perysee");
const custom = computed(() => renamed.value || !!branding.value.logo);
</script>
<template>
    <component
        :is="props.link ? Link : 'span'"
        :href="props.link ? page.props.links['sites.index'] : undefined"
        class="perysee-brand"
        :aria-label="branding.name"
        ><template v-if="branding.logo"
            ><img
                :class="['brand-logo-custom', { 'brand-logo-light': branding.logo_dark }]"
                :src="branding.logo"
                alt="" /><img
                v-if="branding.logo_dark"
                class="brand-logo-custom brand-logo-dark"
                :src="branding.logo_dark"
                alt=""
        /></template><template v-else-if="!custom"
            ><img
                class="brand-logo-light"
                :src="`${page.props.assets.logo}?v=${brand.version}`"
                width="304"
                height="416"
                alt=""
            /><img
                class="brand-logo-dark"
                :src="`${page.props.assets.logo.replace(/logo\.svg$/, 'logo-dark.svg')}?v=${brand.version}`"
                width="304"
                height="416"
                alt=""
        /></template>
        <span v-if="renamed">{{ branding.name }}</span
        ><span v-else-if="!custom" class="brand-name">Perysee</span></component
    >
</template>
