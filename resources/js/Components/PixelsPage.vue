<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { confirmAction } from "../confirm.mjs";
import { computed, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import EmptyState from "./EmptyState.vue";
import { CONSENT_ATTRIBUTE, SENDERS, consentText, pixelCode, senderCode } from "../pixels.mjs";
const props = defineProps(["embedded", "screen", "website", "siteLinks", "pixels", "pixelBase", "period", "createUrl", "consentRequired", "activeLimit", "pixelSites", "days"]);
const purposes = [
    { value: "email", label: "E-mail", description: "Counts the e-mails whose images were loaded." },
    { value: "page", label: "Your pages, without JavaScript", description: "Counts the visitors whose browser runs no script, next to the tracking snippet." },
    { value: "other", label: "Another platform", description: "A marketplace, a forum or a profile that accepts an image but no script." },
];
const purposeLabel = Object.fromEntries(purposes.map((purpose) => [purpose.value, purpose.label]));
const workspace = computed(() => props.screen === "pixels");
const active = computed(() => (props.pixels ?? []).filter((pixel) => !pixel.revoked_at));
const revoked = computed(() => (props.pixels ?? []).filter((pixel) => pixel.revoked_at));
const form = useForm({ name: "", purpose: "email", records: "event", event_name: "email_open", path: "", recipient_consent: false, consent_source: "" });
// Attesting or withdrawing the consent of the recipients of one e-mail pixel, from its row.
const attesting = ref(null);
const consentForm = useForm({ recipient_consent: true, consent_source: "" });
function openAttest(pixel) {
    attesting.value = pixel.id;
    consentForm.reset();
    consentForm.clearErrors();
}
function attest(pixel) {
    consentForm.put(pixel.consent_url, { preserveScroll: true, onSuccess: () => (attesting.value = null) });
}
async function withdraw(pixel) {
    const description = props.consentRequired
        ? "Its loads stop being recorded on this site, which asks for consent."
        : "Its loads are still recorded, without consent, and the audit counts it again.";
    if (await confirmAction({ title: `Withdraw the consent of "${pixel.name}"?`, description, confirmLabel: "Withdraw", danger: true })) {
        router.put(pixel.consent_url, { recipient_consent: false }, { preserveScroll: true });
    }
}
// The event name follows the use until the person writes their own.
const suggested = { email: "email_open", page: "page_load", other: "pixel_load" };
watch(
    () => form.purpose,
    (purpose, previous) => {
        if (form.event_name === "" || form.event_name === suggested[previous]) {
            form.event_name = suggested[purpose];
        }
    },
);
const number = new Intl.NumberFormat("en");
const day = (value) => (value ? new Intl.DateTimeFormat("en", { dateStyle: "medium", timeZone: "UTC" }).format(new Date(`${value}T00:00:00Z`)) : "");
const share = (pixel) => (pixel.loads ? Math.round((pixel.proxied / pixel.loads) * 100) : 0);
// One bar per day of the period, oldest first: the shape of the loads at a glance.
function bars(pixel) {
    if (!props.period) {
        return [];
    }
    const start = new Date(`${props.period.from}T00:00:00Z`);
    const values = Array.from({ length: props.period.days }, (_, index) => {
        const date = new Date(start.getTime() + index * 86400000).toISOString().slice(0, 10);
        return { date, loads: pixel.days?.[date] ?? 0 };
    });
    const max = Math.max(1, ...values.map((value) => value.loads));
    return values.map((value) => ({ ...value, height: value.loads ? Math.max(8, Math.round((value.loads / max) * 100)) : 0 }));
}
// The code of an e-mail pixel follows the sending tool and the campaign chosen above the list.
const sender = ref("brevo");
const campaign = ref("");
const senderItems = [...SENDERS.map((entry) => ({ value: entry.value, label: entry.label })), { value: "none", label: "No condition" }];
const codeOf = (pixel) => (pixel.purpose === "email" ? senderCode(props.pixelBase, pixel, sender.value, campaign.value) : pixelCode(props.pixelBase, pixel));
const hasEmail = computed(() => active.value.some((pixel) => pixel.purpose === "email"));
// The sentence of the checkbox of the signup form, in the two languages, with the name of the site.
const consentTexts = computed(() => [
    { lang: "en", label: "English", text: consentText("en", props.website?.name) },
    { lang: "fr", label: "French", text: consentText("fr", props.website?.name) },
]);
const copiedText = ref(null);
async function copyText(entry) {
    try {
        await navigator.clipboard.writeText(entry.text);
        copiedText.value = entry.lang;
    } catch {
        copiedText.value = null;
    }
}
const copied = ref(null);
const copyFailed = ref(null);
async function copy(pixel) {
    try {
        await navigator.clipboard.writeText(codeOf(pixel));
        copied.value = pixel.id;
        copyFailed.value = null;
    } catch {
        copied.value = null;
        copyFailed.value = pixel.id;
    }
}
function create() {
    form.post(props.createUrl, { preserveScroll: true, onSuccess: () => form.reset("name", "path") });
}
async function revoke(pixel) {
    if (await confirmAction({ title: `Revoke "${pixel.name}"?`, description: "Its loads stop being recorded at once, including in e-mails already sent. Its figures stay.", confirmLabel: "Revoke", danger: true })) {
        router.delete(pixel.revoke_url, { preserveScroll: true });
    }
}
</script>
<template>
    <h2 v-if="embedded" class="mb-3 mt-8 text-base font-semibold">Pixels</h2>
    <div v-else class="page-heading">
        <div>
            <h1>{{ workspace ? "E-mail pixels" : "Pixels" }}</h1>
            <p v-if="workspace" class="text-sm text-muted">The active pixels of your sites over the last {{ days }} days. Create and revoke them from each site.</p>
            <p v-else class="text-sm text-muted">An image that records a load where the tracking script cannot run: in an e-mail, a page without JavaScript or another platform.</p>
        </div>
    </div>

    <template v-if="workspace">
        <UCard>
            <EmptyState
                v-if="!active.length"
                inset
                icon="i-tabler-square-dot"
                title="No pixel yet"
                description="Pixels are created from the page of a site."
                :actions="(pixelSites ?? []).slice(0, 3).map((site) => ({ label: site.name, to: site.url, color: 'neutral', variant: 'outline' }))"
            />
            <table v-else class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs text-muted">
                        <th class="py-2 pr-3 font-medium">Pixel</th>
                        <th class="py-2 pr-3 font-medium">Site</th>
                        <th class="py-2 pr-3 font-medium">Records</th>
                        <th class="py-2 text-right font-medium">Loads</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-default">
                    <tr v-for="pixel in active" :key="pixel.id">
                        <td class="py-2.5 pr-3 font-medium">{{ pixel.name }}</td>
                        <td class="py-2.5 pr-3"><ULink :to="pixel.site.url" class="text-default hover:underline">{{ pixel.site.name }}</ULink></td>
                        <td class="py-2.5 pr-3 text-muted"><code>{{ pixel.records === "event" ? pixel.event_name : pixel.path }}</code></td>
                        <td class="py-2.5 text-right tabular-nums">{{ number.format(pixel.loads) }}</td>
                    </tr>
                </tbody>
            </table>
        </UCard>
    </template>

    <template v-else>
        <UAlert
            v-if="consentRequired"
            class="mb-5"
            color="warning"
            variant="soft"
            icon="i-tabler-alert-triangle"
            title="This site asks for consent before measuring"
            description="A pixel cannot ask for it, so only the e-mail pixels whose recipients agreed when they subscribed, as you attest on each of them, are recorded here."
        />
        <UCard v-if="createUrl" class="mb-5">
            <template #header><h2 class="text-sm font-medium">New pixel</h2></template>
            <form class="space-y-4" @submit.prevent="create">
                <UFormField label="Name" hint="For you, e.g. the name of the newsletter" :error="form.errors.name">
                    <UInput v-model="form.name" maxlength="120" class="w-full" />
                </UFormField>
                <UFormField label="Used in" :error="form.errors.purpose">
                    <URadioGroup v-model="form.purpose" :items="purposes" />
                </UFormField>
                <div v-if="form.purpose === 'email'" class="space-y-3 rounded-md border border-default p-3">
                    <p class="text-sm text-muted">In the EU, measuring whether an e-mail was opened needs the consent of its recipient. Ask for it when people subscribe, and put this pixel only in e-mails sent to those who agreed.</p>
                    <details class="text-sm">
                        <summary class="cursor-pointer text-muted">Text for the checkbox of your signup form</summary>
                        <div class="mt-2 space-y-2">
                            <div v-for="entry in consentTexts" :key="entry.lang" class="flex flex-wrap items-start gap-2">
                                <p class="min-w-0 flex-1 rounded-md bg-elevated px-3 py-2"><span class="text-xs text-muted">{{ entry.label }}</span><br />{{ entry.text }}</p>
                                <UButton :icon="copiedText === entry.lang ? 'i-tabler-check' : 'i-tabler-copy'" :label="copiedText === entry.lang ? 'Copied' : 'Copy'" color="neutral" variant="outline" size="sm" @click="copyText(entry)" />
                            </div>
                            <p class="text-xs text-muted">
                                Store the answer in a contact attribute named <code>{{ CONSENT_ATTRIBUTE }}</code> (yes for those who tick it): the code of the pixel loads it only for them.
                            </p>
                        </div>
                    </details>
                    <UCheckbox v-model="form.recipient_consent" label="The recipients of this pixel agreed to the measurement of their opens" />
                    <UFormField v-if="form.recipient_consent" label="Where they agreed" hint="Kept with the attestation" :error="form.errors.consent_source">
                        <UInput v-model="form.consent_source" maxlength="160" placeholder="Signup form of the newsletter" class="w-full" />
                    </UFormField>
                </div>
                <UAlert
                    v-else-if="consentRequired"
                    color="warning"
                    variant="soft"
                    icon="i-tabler-alert-triangle"
                    description="This site asks for consent: the loads of this pixel will not be recorded."
                />
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <UFormField label="Each load records" :error="form.errors.records">
                        <URadioGroup v-model="form.records" :items="[{ value: 'event', label: 'An event' }, { value: 'pageview', label: 'A page view' }]" />
                    </UFormField>
                    <UFormField v-if="form.records === 'event'" label="Event name" hint="Shown in Events and usable in goals" :error="form.errors.event_name">
                        <UInput v-model="form.event_name" maxlength="64" class="w-full" />
                    </UFormField>
                    <UFormField v-else label="Page path" hint="The page the view is counted on" :error="form.errors.path">
                        <UInput v-model="form.path" maxlength="512" placeholder="/newsletter" class="w-full" />
                    </UFormField>
                </div>
                <UButton type="submit" label="Create pixel" icon="i-tabler-plus" :loading="form.processing" />
            </form>
        </UCard>

        <UCard>
            <template #header>
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-sm font-medium">Active pixels</h2>
                    <span v-if="period" class="text-xs text-muted">Loads from {{ day(period.from) }} to {{ day(period.to) }}</span>
                </div>
            </template>
            <div v-if="hasEmail" class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <UFormField label="Your sending tool" :hint="sender === 'none' ? 'Every recipient loads the pixel' : `Only contacts with ${CONSENT_ATTRIBUTE} load the pixel`">
                    <USelect v-model="sender" :items="senderItems" class="w-full" />
                </UFormField>
                <UFormField label="Campaign" hint="Optional, added as ?c=">
                    <UInput v-model="campaign" maxlength="64" placeholder="december-newsletter" class="w-full" />
                </UFormField>
            </div>
            <EmptyState v-if="!active.length" inset icon="i-tabler-square-dot" title="No pixel yet" :description="createUrl ? 'Create one above, then copy its code.' : 'Someone who manages the measurement of this site can create one.'" :actions="[]" />
            <ul v-else class="divide-y divide-default">
                <li v-for="pixel in active" :key="pixel.id" class="space-y-3 py-4 first:pt-0 last:pb-0">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 space-y-1">
                            <p class="flex flex-wrap items-center gap-2 text-sm font-medium">
                                <span class="break-words">{{ pixel.name }}</span>
                                <UBadge color="neutral" variant="soft" :label="purposeLabel[pixel.purpose]" />
                            </p>
                            <p v-if="pixel.purpose === 'email'" class="flex flex-wrap items-center gap-2 text-xs text-muted">
                                <UBadge
                                    v-if="pixel.consent?.basis === 'recipient'"
                                    color="success"
                                    variant="soft"
                                    icon="i-tabler-shield-check"
                                    label="Consent attested"
                                />
                                <UBadge v-else :color="consentRequired ? 'warning' : 'neutral'" variant="soft" :label="consentRequired ? 'Blocked: no attested consent' : 'No attested consent'" />
                                <span v-if="pixel.consent?.basis === 'recipient'">{{ pixel.consent.source }}, {{ day(pixel.consent.attested_at?.slice(0, 10)) }}</span>
                                <template v-if="pixel.consent_url">
                                    <UButton v-if="pixel.consent?.basis === 'recipient'" label="Withdraw" color="neutral" variant="link" size="xs" @click="withdraw(pixel)" />
                                    <UButton v-else-if="attesting !== pixel.id" label="Attest consent" color="neutral" variant="link" size="xs" @click="openAttest(pixel)" />
                                </template>
                            </p>
                            <form v-if="attesting === pixel.id" class="flex flex-wrap items-end gap-2" @submit.prevent="attest(pixel)">
                                <UFormField label="Where the recipients agreed" :error="consentForm.errors.consent_source" class="min-w-64 flex-1">
                                    <UInput v-model="consentForm.consent_source" maxlength="160" placeholder="Signup form of the newsletter" class="w-full" />
                                </UFormField>
                                <UButton type="submit" label="Attest" size="sm" :loading="consentForm.processing" />
                                <UButton label="Cancel" color="neutral" variant="ghost" size="sm" @click="attesting = null" />
                            </form>
                            <p class="text-xs text-muted">
                                Records <template v-if="pixel.records === 'event'">the event <code>{{ pixel.event_name }}</code></template
                                ><template v-else>a view of <code>{{ pixel.path }}</code></template>
                            </p>
                        </div>
                        <UButton v-if="pixel.revoke_url" label="Revoke" icon="i-tabler-trash" color="error" variant="ghost" size="sm" @click="revoke(pixel)" />
                    </div>
                    <div class="flex flex-wrap items-end gap-x-8 gap-y-3">
                        <div>
                            <p class="text-xs text-muted">Loads</p>
                            <p class="text-xl font-semibold tabular-nums">{{ number.format(pixel.loads) }}</p>
                        </div>
                        <div v-if="pixel.purpose === 'email'">
                            <p class="text-xs text-muted">Through a mail proxy</p>
                            <p class="text-xl font-semibold tabular-nums">{{ share(pixel) }} %</p>
                        </div>
                        <div v-if="pixel.last_load">
                            <p class="text-xs text-muted">Last load</p>
                            <p class="text-sm">{{ day(pixel.last_load) }}</p>
                        </div>
                        <div class="pixel-bars" role="img" :aria-label="`Loads per day over the last ${period?.days} days`">
                            <span v-for="bar in bars(pixel)" :key="bar.date" :class="{ empty: !bar.loads }" :style="{ height: bar.loads ? bar.height + '%' : '2px' }" :title="`${day(bar.date)}: ${number.format(bar.loads)}`" />
                        </div>
                    </div>
                    <p v-if="pixel.campaigns.length" class="text-xs text-muted">
                        Campaigns: <span v-for="(campaign, index) in pixel.campaigns" :key="campaign.campaign"><code>{{ campaign.campaign }}</code> {{ number.format(campaign.loads) }}<template v-if="index < pixel.campaigns.length - 1">, </template></span>
                    </p>
                    <div>
                        <pre class="code-block code-wrap select-all" tabindex="0" :aria-label="`Code of ${pixel.name}`"><code>{{ codeOf(pixel) }}</code></pre>
                        <div class="mt-2 flex flex-wrap items-center gap-3">
                            <UButton :icon="copied === pixel.id ? 'i-tabler-check' : 'i-tabler-copy'" :label="copied === pixel.id ? 'Copied' : 'Copy code'" color="neutral" variant="outline" size="sm" @click="copy(pixel)" />
                            <span v-if="pixel.purpose !== 'email'" class="text-xs text-muted">Add <code>?c=name</code> to the address to tell campaigns apart.</span>
                        </div>
                        <p v-if="copyFailed === pixel.id" role="alert" class="mt-2 text-sm text-warning">Copy unavailable. Select the code above and copy it manually.</p>
                    </div>
                </li>
            </ul>
            <p v-if="active.length && active.some((pixel) => pixel.purpose === 'email')" class="mt-4 text-xs text-muted">
                Loads are not readers: an e-mail opened twice counts twice, and some mail apps load the images before anyone reads them.
            </p>
        </UCard>

        <UCard v-if="revoked.length" class="mt-5">
            <template #header><h2 class="text-sm font-medium">Revoked</h2></template>
            <ul class="divide-y divide-default text-sm">
                <li v-for="pixel in revoked" :key="pixel.id" class="flex flex-wrap justify-between gap-2 py-2 first:pt-0 last:pb-0">
                    <span>{{ pixel.name }}</span>
                    <span class="text-xs text-muted">{{ number.format(pixel.loads) }} loads in the period</span>
                </li>
            </ul>
        </UCard>
    </template>
</template>
<style scoped>
.pixel-bars {
    display: flex;
    align-items: flex-end;
    gap: 2px;
    height: 2.25rem;
    flex: 1 1 12rem;
    max-width: 22rem;
}
.pixel-bars span {
    flex: 1;
    border-radius: 1px;
    background: color-mix(in srgb, var(--ui-primary) 70%, transparent);
}
.pixel-bars span.empty {
    background: var(--ui-border);
}
</style>
