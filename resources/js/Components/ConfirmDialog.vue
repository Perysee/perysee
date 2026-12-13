<script setup>
import { onBeforeUnmount, onMounted } from "vue";
import { answerConfirm, confirmState } from "../confirm.mjs";

onMounted(() => (confirmState.mounted = true));
onBeforeUnmount(() => {
    answerConfirm(false);
    confirmState.mounted = false;
});
</script>
<template>
    <UModal :open="confirmState.open" :title="confirmState.title" :description="confirmState.description || undefined" @update:open="(open) => !open && answerConfirm(false)">
        <template #footer>
            <div class="flex w-full justify-end gap-2">
                <UButton label="Cancel" color="neutral" variant="ghost" @click="answerConfirm(false)" />
                <UButton :label="confirmState.confirmLabel" :color="confirmState.danger ? 'error' : 'primary'" data-confirm @click="answerConfirm(true)" />
            </div>
        </template>
    </UModal>
</template>
