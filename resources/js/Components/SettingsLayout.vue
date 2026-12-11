<script setup>
import { Link } from "@inertiajs/vue3";
import NavFlag from "./NavFlag.vue";

// The settings area: one side menu for every setting (built by settingsNav in top-nav.mjs), the page beside it.
defineProps({ groups: { type: Array, required: true } });
</script>
<template>
    <div class="settings-shell">
        <nav class="settings-nav" aria-label="Settings">
            <div v-for="group in groups" :key="group.key" class="settings-nav-group">
                <p class="settings-nav-label">{{ group.label }}</p>
                <Link
                    v-for="item in group.items"
                    :key="item.to"
                    :href="item.to"
                    class="settings-nav-link"
                    :class="{ 'is-active': item.active }"
                    :aria-current="item.active ? 'page' : undefined"
                >
                    <UIcon v-if="item.icon" :name="item.icon" class="settings-nav-icon" aria-hidden="true" />
                    <span>{{ item.label }}</span>
                    <NavFlag :item="item" />
                </Link>
            </div>
        </nav>
        <div class="settings-page">
            <slot />
        </div>
    </div>
</template>
