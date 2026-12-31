<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { ref, computed } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import SettingsSection from "./ui/SettingsSection.vue";

const ERRORS_HELP = "Event js_error with the message of an error and the file and line, at most five per page. Addresses, e-mails and long numbers are removed from the message; no stack trace is read.";
const VISITORS_HELP = "Counts visitors per day without a cookie: the address and browser are hashed with a salt destroyed every day. This still processes personal data; check what your privacy notice and consent say.";
const READING_HELP = "Time each page stays on screen and how far down it is seen, added to daily counters. No event is stored.";
const VITALS_HELP = "Loading, reaction and stability of each page, graded in the browser and added to daily counters. No event is stored; audience figures do not change.";
const FORMS_HELP = "Events form_start, form_submit, form_error and form_abandon, with the name of the form and of the field, never what is typed. A form marked data-perysee-ignore, a password field and a search form are left alone.";
const SEARCH_HELP = "The address parameters that carry the term your visitors search for, such as q,s (event site_search). Leave empty to turn it off. A term can hold personal data: it is lowered, cut to 48 characters and filtered before it is kept.";
const props = defineProps(["website", "timezones", "currencies", "siteLinks", "canUpdate"]);
const page = usePage(),
    deleting = ref(false);
const form = useForm({
    name: props.website.name || "",
    domain: props.website.domain || "",
    allowed_domains: (props.website.allowed_domains || []).join("\n"),
    timezone: props.website.timezone || "UTC",
    currency: props.website.currency || "",
    excluded_paths: (props.website.excluded_paths || []).join("\n"),
    blocked_referrers: (props.website.blocked_referrers || []).join("\n"),
    tracking_mode: props.website.tracking_mode || "pageviews",
    consent_required: props.website.consent_required ?? true,
    track_outbound: props.website.track_outbound ?? false,
    track_downloads: props.website.track_downloads ?? false,
    track_404: props.website.track_404 ?? false,
    track_forms: props.website.track_forms ?? false,
    track_errors: props.website.track_errors ?? false,
    track_vitals: props.website.track_vitals ?? false,
    track_reading: props.website.track_reading ?? false,
    track_visitors: props.website.track_visitors ?? false,
    search_params: props.website.search_params || "",
    search_empty: props.website.search_empty || "",
});
const removal = useForm({ confirmation: "" });
const editing = computed(() => !!props.website.id);
// An empty currency is sent as an empty string, which the server stores as "not set".
form.transform((data) => ({ ...data, currency: data.currency || "" }));
const submit = () =>
    editing.value
        ? form.put(props.siteLinks.update, { preserveScroll: true })
        : form.post(page.props.links["sites.store"]);
import PageHeading from "./ui/PageHeading.vue";
</script>
<template>
    <PageHeading>
        <template #title>{{ editing ? "Settings" : "Add site" }}</template>
        <template #description>
            {{ editing ? website.domain : "Step 1 of 3: your website. Then install Lueur and check the first visit." }}
        </template>
        <template #actions>
            <UButton v-if="editing && siteLinks?.onboarding" :to="siteLinks.onboarding" icon="i-tabler-route" color="neutral" variant="ghost" label="Installation guide" />
            <UButton :to="editing ? siteLinks.show : page.props.links['sites.index']" label="Cancel" color="neutral" variant="outline" />
            <UButton type="submit" form="site-form" :loading="form.processing" :label="editing ? 'Save changes' : 'Create site'" />
        </template>
    </PageHeading>
    <UForm id="site-form" :state="form" @submit="submit">
        <SettingsSection title="Site" description="How it appears in Perysee.">
            <UFormField label="Site name" name="name" :error="form.errors.name" required><UInput v-model="form.name" maxlength="150" class="w-full" autofocus /></UFormField>
            <UFormField label="Primary domain" name="domain" :error="form.errors.domain" help="Domain only, without https:// or a path." required><UInput v-model="form.domain" placeholder="example.com" maxlength="253" class="w-full" /></UFormField>
            <UFormField label="Additional allowed domains" name="allowed_domains" :error="form.errors.allowed_domains" help="One domain per line, up to 20. The primary domain is included automatically."><UTextarea v-model="form.allowed_domains" :rows="4" class="w-full" /></UFormField>
            <UFormField label="Reporting timezone" name="timezone" :error="form.errors.timezone" :description="website.first_collected_at ? 'Reporting timezone is locked after the first collection.' : 'Defines reporting days. Stored dates remain UTC.'" required><USelectMenu v-model="form.timezone" :items="timezones" :disabled="!!website.first_collected_at" class="w-full" aria-label="Reporting timezone" /></UFormField>
            <UFormField label="Currency of event values" name="currency" :error="form.errors.currency" description="Label shown next to the value of conversions. Perysee never converts between currencies."><USelectMenu v-model="form.currency" :items="currencies" placeholder="Not set" clear class="w-full" aria-label="Currency of event values" /></UFormField>
        </SettingsSection>
        <SettingsSection title="What is measured" description="Update your tracking snippet after changing measurement settings.">
            <UFormField label="Measurement" name="tracking_mode" :error="form.errors.tracking_mode" description="Sessions expire after 30 minutes of inactivity, at most 24 hours. They are not unique people."><USelect v-model="form.tracking_mode" :items="[{ value: 'pageviews', label: 'Pageviews · no identifier' }, { value: 'sessions', label: 'Pageviews and sessions · first-party cookie' }]" class="w-full" aria-label="Measurement" /></UFormField>
            <fieldset class="set-switches">
                <legend>Automatic tracking</legend>
                <p>Sent as custom events. Off by default: turn on what you need.</p>
                <UFormField name="track_outbound" :error="form.errors.track_outbound"><USwitch v-model="form.track_outbound" label="Outbound links" description="Event outbound with the domain of the link, never its address." /></UFormField>
                <UFormField name="track_downloads" :error="form.errors.track_downloads"><USwitch v-model="form.track_downloads" label="Downloads" description="Event download for PDF, ZIP, Office, CSV, MP3, MP4, DMG and EXE links, with the extension and the file name." /></UFormField>
                <UFormField name="track_404" :error="form.errors.track_404"><USwitch v-model="form.track_404" label="Pages not found" description='Event not_found with the path, on pages that declare &lt;meta name="perysee:status" content="404"&gt;.' /></UFormField>
                <UFormField name="track_errors" :error="form.errors.track_errors"><USwitch v-model="form.track_errors" label="JavaScript errors" :description="ERRORS_HELP" /></UFormField>
                <UFormField name="track_visitors" :error="form.errors.track_visitors"><USwitch v-model="form.track_visitors" label="Daily visitors" :description="VISITORS_HELP" /></UFormField>
                <UFormField name="track_reading" :error="form.errors.track_reading"><USwitch v-model="form.track_reading" label="Reading" :description="READING_HELP" /></UFormField>
                <UFormField name="track_vitals" :error="form.errors.track_vitals"><USwitch v-model="form.track_vitals" label="Performance" :description="VITALS_HELP" /></UFormField>
                <UFormField name="track_forms" :error="form.errors.track_forms"><USwitch v-model="form.track_forms" label="Forms" :description="FORMS_HELP" /></UFormField>
            </fieldset>
            <UFormField name="search_params" label="Internal search" :error="form.errors.search_params" :description="SEARCH_HELP"><UInput v-model="form.search_params" maxlength="160" placeholder="q,s" class="w-full" /></UFormField>
            <UFormField v-if="form.search_params" name="search_empty" label="Search without result" :error="form.errors.search_empty" description="A CSS selector of an element your search page shows only when nothing was found, such as .no-results."><UInput v-model="form.search_empty" maxlength="120" placeholder=".no-results" class="w-full" /></UFormField>
        </SettingsSection>
        <SettingsSection title="Privacy" description="Match this with your consent setup.">
            <UFormField name="consent_required" :error="form.errors.consent_required"><USwitch v-model="form.consent_required" label="Require consent" description="Wait for consent before measurement. Recommended: no cookies does not automatically mean no consent." /></UFormField>
            <UAlert v-if="!form.consent_required" color="warning" variant="subtle" icon="i-tabler-shield-lock" title="Publisher assessment" description="You are choosing automatic measurement. Assess your audience, purposes and applicable rules. Country lookup does not decide whether consent is required." />
            <UFormField label="Excluded paths" name="excluded_paths" :error="form.errors.excluded_paths" help="One per line. A final * matches a prefix: /admin/*."><UTextarea v-model="form.excluded_paths" :rows="4" class="w-full" /></UFormField>
            <UFormField label="Blocked referrers" name="blocked_referrers" :error="form.errors.blocked_referrers" help="One domain per line, subdomains included. Only the view that arrives from it is left out."><UTextarea v-model="form.blocked_referrers" :rows="3" class="w-full" /></UFormField>
        </SettingsSection>
        <UAlert v-if="Object.keys(form.errors).some((key) => key.includes('.'))" color="error" variant="subtle" :description="Object.values(form.errors).join(' ')" class="m-6" />
    </UForm>
    <UCard v-if="editing && canUpdate" class="mt-6"
        ><div class="flex flex-wrap justify-between gap-4 items-center">
            <div>
                <h2 class="text-sm font-medium">Delete site and data</h2>
                <p class="data-note mt-1">
                    Collection stops immediately. Scheduled maintenance removes
                    the data in batches.
                </p>
            </div>
            <UModal
                v-model:open="deleting"
                title="Delete site and data"
                description="This action cannot be undone. Confirm the domain to stop collection and schedule permanent deletion."
                ><UButton
                    label="Delete site"
                    color="error"
                    variant="outline"
                    icon="i-tabler-trash" /><template #body
                    ><UForm
                        :state="removal"
                        class="space-y-5"
                        @submit="removal.delete(siteLinks.destroy)"
                        ><UFormField
                            :label="'Type ' + website.domain + ' to confirm'"
                            name="confirmation"
                            :error="removal.errors.confirmation"
                            ><UInput
                                v-model="removal.confirmation"
                                class="w-full"
                                autocomplete="off"
                        /></UFormField>
                        <div class="flex justify-end gap-2">
                            <UButton
                                label="Cancel"
                                color="neutral"
                                variant="ghost"
                                @click="deleting = false"
                            /><UButton
                                type="submit"
                                label="Delete site"
                                color="error"
                                :disabled="
                                    removal.confirmation !== website.domain
                                "
                                :loading="removal.processing"
                            /></div></UForm></template
            ></UModal></div
    ></UCard>
</template>
