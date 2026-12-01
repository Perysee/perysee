<script setup>
defineProps({ item: { type: Object, required: true } });
</script>
<template>
    <i v-if="item.glyph" class="nav-glyph" aria-hidden="true">{{ item.glyph }}</i>
    <UAvatar v-else-if="item.avatar" v-bind="item.avatar" size="2xs" class="square-avatar" />
    <UIcon v-else-if="item.icon" :name="item.icon" class="nav-icon" aria-hidden="true" />
</template>
