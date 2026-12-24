<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { useForm } from "@inertiajs/vue3";

// "Connect" pressed in a WordPress: what it may read, the site it is about, and the answer.
const props = defineProps(["host", "asked", "choices", "selected", "approveUrl"]);
const form = useForm({ ...props.asked, site: props.selected, refused: false });
const answer = (refused) => {
    form.refused = refused;
    form.post(props.approveUrl);
};
</script>
<template>
    <UCard>
        <template #header>
            <h1 class="text-xl font-semibold">Connect {{ host }}?</h1>
            <p class="text-sm text-muted">This WordPress asks to be connected to your Perysee.</p>
        </template>
        <p v-if="!choices.length" class="text-sm">You manage no site that can be connected. Ask an owner of the site, or add the site first.</p>
        <form v-else class="space-y-5" @submit.prevent="answer(false)">
            <UFormField label="Site measured" name="site">
                <USelect v-model="form.site" :items="choices.map((site) => ({ label: `${site.name} · ${site.domain}`, value: site.id }))" class="w-full" />
            </UFormField>
            <ul class="space-y-2 text-sm text-muted">
                <li>It receives the identifier of the site, to add the tracker to its pages.</li>
                <li>It can read the statistics of this site, and nothing else.</li>
                <li>Its access is revoked at any time under “API access” of the site.</li>
            </ul>
            <div class="flex gap-3">
                <UButton type="submit" label="Connect" :loading="form.processing" />
                <UButton type="button" label="Cancel" color="neutral" variant="outline" :disabled="form.processing" @click="answer(true)" />
            </div>
        </form>
    </UCard>
</template>
