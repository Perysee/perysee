<script setup>
// Shown in place of a screen that could not load or render: never a blank workspace.
defineProps({
    title: { type: String, default: "This page could not load" },
    description: {
        type: String,
        default: "Reload the page. If it happens again, the instance may have been updated or a file is missing: check its logs.",
    },
});
const reload = () => window.location.reload();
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
    />
</template>
