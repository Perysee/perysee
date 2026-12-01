<script setup>
defineProps({ item: { type: Object, required: true } });
</script>
<template>
    <span v-if="item.flag" class="nav-flag"
        ><em aria-hidden="true">{{ item.flag }}</em><span class="sr-only">{{ item.flagLabel }}</span></span
    >
</template>
