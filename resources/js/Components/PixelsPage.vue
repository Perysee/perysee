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
import SectionTitle from "./ui/SectionTitle.vue";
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
// The form of a new pixel opens beside the list; the code of one pixel opens under its row.
const creating = ref(false);
const opened = ref(null);
const toggle = (pixel) => (opened.value = opened.value === pixel.id ? null : pixel.id);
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
    form.post(props.createUrl, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset("name", "path");
            creating.value = false;
            opened.value = active.value[0]?.id ?? null;
        },
    });
}
async function revoke(pixel) {
    if (await confirmAction({ title: `Revoke "${pixel.name}"?`, description: "Its loads stop being recorded at once, including in e-mails already sent. Its figures stay.", confirmLabel: "Revoke", danger: true })) {
        router.delete(pixel.revoke_url, { preserveScroll: true });
    }
}
import ReportTable from "./ui/ReportTable.vue";
const pixelColumns = [
    { accessorKey: "name", header: "Pixel", td: "font-semibold" },
    { id: "site", header: "Site" },
    { id: "records", header: "Records", class: "max-sm:hidden", td: "text-muted" },
    { accessorKey: "loads", header: "Loads", num: true },
];
import PageHeading from "./ui/PageHeading.vue";
</script>
<template>
    <PageHeading v-if="!embedded">
        <template #title>{{ workspace ? "E-mail pixels" : "Pixels" }}</template>
        <template #description>
            <span v-if="workspace">The active pixels of your sites over the last {{ days }} days. Create and revoke them from each site.</span>
            <span v-else>An image that records a load where the tracking script cannot run: in an e-mail, a page without JavaScript or another platform.</span>
        </template>
    </PageHeading>

    <section v-if="workspace" class="sect is-last" aria-label="Pixels">
        <EmptyState
            v-if="!active.length"
            inset
            icon="i-tabler-square-dot"
            title="No pixel yet"
            description="Pixels are created from the page of a site."
            :actions="(pixelSites ?? []).slice(0, 3).map((site) => ({ label: site.name, to: site.url, color: 'neutral', variant: 'outline' }))"
        />
        <ReportTable  v-else dense :rows="active" :columns="pixelColumns">
            <template #site-cell="{ row }"><ULink :to="row.original.site.url" class="text-default hover:underline">{{ row.original.site.name }}</ULink></template>
            <template #records-cell="{ row }"><code>{{ row.original.records === "event" ? row.original.event_name : row.original.path }}</code></template>
            <template #loads-cell="{ row }">{{ number.format(row.original.loads) }}</template>
        </ReportTable>
    </section>

    <template v-else>
        <section class="sect" :class="{ 'is-last': !revoked.length }" aria-label="Pixels">
            <div class="pixel-head">
                <SectionTitle title="Pixels" :meta="period ? `loads from ${day(period.from)} to ${day(period.to)}` : ''" />
                <UButton v-if="createUrl" label="New pixel" icon="i-tabler-plus" size="sm" @click="creating = true" />
            </div>
            <p v-if="consentRequired" class="pixel-note">
                <UIcon name="i-tabler-shield" aria-hidden="true" />This site asks for consent: only the e-mail pixels with an attested consent are recorded.
            </p>
            <EmptyState
                v-if="!active.length"
                inset
                icon="i-tabler-square-dot"
                title="No pixel yet"
                :description="createUrl ? 'A pixel counts the opens of an e-mail, or the visits where the script cannot run.' : 'Someone who manages the measurement of this site can create one.'"
                :actions="createUrl ? [{ label: 'New pixel', icon: 'i-tabler-plus', color: 'neutral', variant: 'outline', onClick: () => (creating = true) }] : []"
            />
            <ul v-else class="pixel-list">
                <li v-for="pixel in active" :key="pixel.id" :class="{ 'is-open': opened === pixel.id }">
                    <div class="pixel-row">
                        <div class="pixel-id">
                            <p>
                                <span class="name">{{ pixel.name }}</span>
                                <UBadge color="neutral" variant="soft" size="sm" :label="purposeLabel[pixel.purpose]" />
                                <template v-if="pixel.purpose === 'email'">
                                    <UBadge v-if="pixel.consent?.basis === 'recipient'" color="success" variant="soft" size="sm" icon="i-tabler-shield-check" label="Consent attested" />
                                    <UBadge v-else :color="consentRequired ? 'warning' : 'neutral'" variant="soft" size="sm" :label="consentRequired ? 'Blocked: no attested consent' : 'No attested consent'" />
                                </template>
                            </p>
                            <small>
                                Records <template v-if="pixel.records === 'event'">the event <code>{{ pixel.event_name }}</code></template
                                ><template v-else>a view of <code>{{ pixel.path }}</code></template
                                ><template v-if="pixel.last_load"> · last load {{ day(pixel.last_load) }}</template>
                            </small>
                        </div>
                        <div class="pixel-bars" role="img" :aria-label="`Loads per day over the last ${period?.days} days`">
                            <span v-for="bar in bars(pixel)" :key="bar.date" :class="{ empty: !bar.loads }" :style="{ height: bar.loads ? bar.height + '%' : '2px' }" :title="`${day(bar.date)}: ${number.format(bar.loads)}`" />
                        </div>
                        <p class="pixel-loads"><b>{{ number.format(pixel.loads) }}</b><small>{{ pixel.purpose === "email" ? `${share(pixel)} % by proxy` : "loads" }}</small></p>
                        <UButton label="Code" trailing-icon="i-tabler-chevron-down" color="neutral" variant="outline" size="sm" :aria-expanded="opened === pixel.id" @click="toggle(pixel)" />
                    </div>
                    <div v-if="opened === pixel.id" class="pixel-detail">
                        <div v-if="pixel.purpose === 'email'" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <UFormField label="Your sending tool" :hint="sender === 'none' ? 'Every recipient loads the pixel' : `Only contacts with ${CONSENT_ATTRIBUTE} load it`">
                                <USelect v-model="sender" :items="senderItems" class="w-full" />
                            </UFormField>
                            <UFormField label="Campaign" hint="Optional, added as ?c=">
                                <UInput v-model="campaign" maxlength="64" placeholder="december-newsletter" class="w-full" />
                            </UFormField>
                        </div>
                        <pre class="code-block code-wrap select-all" tabindex="0" :aria-label="`Code of ${pixel.name}`"><code>{{ codeOf(pixel) }}</code></pre>
                        <p v-if="copyFailed === pixel.id" role="alert" class="text-sm text-warning">Copy unavailable. Select the code above and copy it manually.</p>
                        <div class="flex flex-wrap items-center gap-3">
                            <UButton :icon="copied === pixel.id ? 'i-tabler-check' : 'i-tabler-copy'" :label="copied === pixel.id ? 'Copied' : 'Copy code'" size="sm" @click="copy(pixel)" />
                            <span v-if="pixel.purpose !== 'email'" class="text-xs text-muted">Add <code>?c=name</code> to the address to tell campaigns apart.</span>
                            <span class="grow" />
                            <template v-if="pixel.consent_url">
                                <UButton v-if="pixel.consent?.basis === 'recipient'" label="Withdraw consent" color="neutral" variant="ghost" size="sm" @click="withdraw(pixel)" />
                                <UButton v-else-if="attesting !== pixel.id" label="Attest consent" color="neutral" variant="ghost" size="sm" @click="openAttest(pixel)" />
                            </template>
                            <UButton v-if="pixel.revoke_url" label="Revoke" icon="i-tabler-trash" color="error" variant="ghost" size="sm" @click="revoke(pixel)" />
                        </div>
                        <form v-if="attesting === pixel.id" class="flex flex-wrap items-end gap-2" @submit.prevent="attest(pixel)">
                            <UFormField label="Where the recipients agreed" :error="consentForm.errors.consent_source" class="min-w-64 flex-1">
                                <UInput v-model="consentForm.consent_source" maxlength="160" placeholder="Signup form of the newsletter" class="w-full" />
                            </UFormField>
                            <UButton type="submit" label="Attest" size="sm" :loading="consentForm.processing" />
                            <UButton label="Cancel" color="neutral" variant="ghost" size="sm" @click="attesting = null" />
                        </form>
                        <p v-if="pixel.consent?.basis === 'recipient'" class="text-xs text-muted">Consent: {{ pixel.consent.source }}, {{ day(pixel.consent.attested_at?.slice(0, 10)) }}</p>
                        <p v-if="pixel.campaigns.length" class="text-xs text-muted">
                            Campaigns: <span v-for="(entry, index) in pixel.campaigns" :key="entry.campaign"><code>{{ entry.campaign }}</code> {{ number.format(entry.loads) }}<template v-if="index < pixel.campaigns.length - 1">, </template></span>
                        </p>
                    </div>
                </li>
            </ul>
            <p v-if="hasEmail" class="mt-3 text-xs text-muted">Loads are not readers: an e-mail opened twice counts twice, and some mail apps load the images before anyone reads them.</p>
        </section>

        <section v-if="revoked.length" class="sect is-last" aria-label="Revoked pixels">
            <details>
                <summary class="cursor-pointer text-sm text-muted">{{ revoked.length }} revoked</summary>
                <ul class="mt-2 divide-y divide-default text-sm">
                    <li v-for="pixel in revoked" :key="pixel.id" class="flex flex-wrap justify-between gap-2 py-2">
                        <span>{{ pixel.name }}</span>
                        <span class="text-xs text-muted">{{ number.format(pixel.loads) }} loads in the period</span>
                    </li>
                </ul>
            </details>
        </section>

        <USlideover v-if="createUrl" v-model:open="creating" title="New pixel" description="An image that records a load where the tracking script cannot run.">
            <template #body>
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
            </template>
        </USlideover>
    </template>
</template>
<style scoped>
.pixel-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
.pixel-note { display: flex; align-items: center; gap: 8px; margin-bottom: 12px; font-size: 13px; color: var(--ui-text-muted); }
.pixel-list > li { border-top: 1px solid var(--ui-border); }
.pixel-row { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 24px; padding: 14px 0; }
.pixel-id { flex: 1 1 18rem; min-width: 0; }
.pixel-id p { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.pixel-id .name { font-weight: 600; overflow-wrap: anywhere; }
.pixel-id small, .pixel-loads small { display: block; font-size: 12px; color: var(--ui-text-muted); }
.pixel-loads { min-width: 5.5rem; text-align: right; font-variant-numeric: tabular-nums; }
.pixel-loads b { font-size: 18px; }
.pixel-detail { display: flex; flex-direction: column; gap: 12px; padding: 0 0 16px; }
.pixel-bars { display: flex; align-items: flex-end; gap: 2px; height: 2rem; flex: 0 1 12rem; }
.pixel-bars span { flex: 1; min-width: 2px; border-radius: 1px; background: color-mix(in srgb, var(--ui-primary) 70%, transparent); }
.pixel-bars span.empty { background: var(--ui-border); }
@media (max-width: 640px) { .pixel-bars { display: none; } }
</style>
