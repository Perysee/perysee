<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, ref } from "vue";
import { LINK_DEFAULTS, campaignLink } from "../emails.mjs";
import SectionTitle from "./ui/SectionTitle.vue";
const props = defineProps(["website", "siteLinks"]);
const address = ref(props.website?.domain ? `https://${props.website.domain}/` : "");
const campaign = ref("");
const source = ref(LINK_DEFAULTS.source);
const medium = ref(LINK_DEFAULTS.medium);
const content = ref("");
const link = computed(() => campaignLink(address.value, { campaign: campaign.value, source: source.value, medium: medium.value, content: content.value }));
const copied = ref(false);
async function copy() {
    try {
        await navigator.clipboard.writeText(link.value);
        copied.value = true;
    } catch {
        copied.value = false;
    }
}
import PageHeading from "./ui/PageHeading.vue";
</script>
<template>
    <PageHeading>
        <template #title>Campaign links</template>
        <template #description>
            Tag the links of an e-mail with its campaign.
        </template>
        <template #actions>
            <UButton v-if="siteLinks?.emails" :to="siteLinks.emails" label="E-mail campaigns" icon="i-tabler-mail" color="neutral" variant="outline" size="sm" />
        </template>
    </PageHeading>
    <div class="link-builder">
        <section class="sect is-last" aria-label="The link">
            <form class="space-y-4" @submit.prevent>
                <UFormField label="Page of your site" hint="Where the link leads">
                    <UInput v-model="address" type="url" placeholder="https://example.com/offer" class="w-full" @input="copied = false" />
                </UFormField>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <UFormField label="Campaign" hint="The same name as ?c= of the pixel">
                        <UInput v-model="campaign" maxlength="64" placeholder="december-newsletter" class="w-full" @input="copied = false" />
                    </UFormField>
                    <UFormField label="Link in the e-mail" hint="Optional, e.g. button or footer">
                        <UInput v-model="content" maxlength="64" class="w-full" @input="copied = false" />
                    </UFormField>
                    <UFormField label="Source">
                        <UInput v-model="source" maxlength="64" class="w-full" @input="copied = false" />
                    </UFormField>
                    <UFormField label="Medium">
                        <UInput v-model="medium" maxlength="64" class="w-full" @input="copied = false" />
                    </UFormField>
                </div>
            </form>
        </section>
        <section class="sect is-last link-result" aria-label="Link to put in the e-mail">
            <SectionTitle title="Link to put in the e-mail" />
            <pre v-if="link" class="code-block code-wrap select-all" tabindex="0" aria-label="Campaign link"><code>{{ link }}</code></pre>
            <p v-else class="text-sm text-warning">Write the full address of a page, starting with https://.</p>
            <UButton v-if="link" class="mt-3" :icon="copied ? 'i-tabler-check' : 'i-tabler-copy'" :label="copied ? 'Copied' : 'Copy link'" size="sm" @click="copy" />
            <p class="mt-5 text-sm text-muted">Its visits are counted in Campaigns. Nothing is added to the e-mail and there is no consent to ask: the way to measure an e-mail whose recipients did not agree to a pixel.</p>
        </section>
    </div>
</template>
<style scoped>
.link-builder {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 22rem);
    flex: 1;
}
.link-result {
    border-left: 1px solid var(--ui-border);
}
@media (max-width: 1000px) {
    .link-builder {
        grid-template-columns: minmax(0, 1fr);
    }
    .link-result {
        border-left: 0;
        border-top: 1px solid var(--ui-border);
    }
}
</style>
