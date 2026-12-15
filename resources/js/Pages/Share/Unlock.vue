<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { onMounted } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import BrandLogo from "../../Components/BrandLogo.vue";
import { applyBrand } from "../../branding.mjs";
const page = usePage();
onMounted(() => applyBrand(page.props.branding, page.props.assets.favicon));
const form = useForm({ password: "" });
const submit = () => form.post(`${page.props.currentUrl}/unlock`, { onFinish: () => form.reset("password") });
</script>
<template>
    <UApp>
        <main class="share-shell flex min-h-screen items-center justify-center px-4">
            <div class="brand-panel flex w-full max-w-sm flex-col gap-4 p-6">
            <BrandLogo :link="false" />
            <h1 class="text-lg font-semibold">This shared report is protected</h1>
            <form class="space-y-3" @submit.prevent="submit">
                <UFormField label="Password" :error="form.errors.password">
                    <UInput v-model="form.password" type="password" autocomplete="off" maxlength="128" class="w-full" autofocus />
                </UFormField>
                <UButton type="submit" label="View report" block :loading="form.processing" />
            </form>
            </div>
        </main>
    </UApp>
</template>
