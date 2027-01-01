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
import { computed } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
const props = defineProps(["license"]);
const page = usePage();
const url = computed(() => page.props.links["settings.license"]);
const form = useForm({ key: "" });
const states = {
    valid: ["success", "Active"],
    expired: ["warning", "Expired"],
    revoked: ["error", "Revoked"],
    none: ["neutral", "No license"],
};
const badge = computed(() => states[props.license.state] ?? states.none);
const date = (value) => (value ? new Date(value).toLocaleString() : "—");
const day = (value) => new Date(value).toLocaleDateString();
// The account tracks more sites than its plan covers: a warning first, then this instance may lose the plan.
const overLimit = computed(() => {
    if (!props.license.over_limit) return null;
    const sites = props.license.sites;
    const covered = props.license.max_sites;
    const count = sites && covered ? `Your instances track ${sites} sites, and your plan covers ${covered}.` : "Your instances track more sites than your plan covers.";
    if (props.license.over_limit_state === "cut") {
        return { color: "error", title: "Over the number of sites of the account", description: "This instance goes over the sites of the plan, so it only has the free features. Choose a plan with more sites, or remove sites, then check now." };
    }
    const until = props.license.over_limit_until ? ` Everything keeps working until ${day(props.license.over_limit_until)}; after that, the instances that go over the plan, the last linked first, lose the paid modules.` : "";
    return { color: "warning", title: "More sites than your plan covers", description: `${count}${until} Choose a plan with more sites in your Perysee account, or remove sites.` };
});
const activate = () => form.post(url.value, { preserveScroll: true, onSuccess: () => form.reset() });
const refresh = () => router.post(page.props.links["settings.license.refresh"], {}, { preserveScroll: true });
const deactivate = async () => {
    if (await confirmAction({ title: "Deactivate the license of this instance?", description: "Paid modules stop until a license is activated again. No data is deleted.", confirmLabel: "Deactivate", danger: true })) {
        router.delete(url.value, { preserveScroll: true });
    }
};
import PageHeading from "./ui/PageHeading.vue";
</script>
<template>
    <PageHeading>
        <template #title>License</template>
        <template #description>
            Links this instance to your Perysee account for the modules of your plan. Collection and your data never depend on it.
        </template>
        <template #actions>
            <UBadge :color="badge[0]" variant="subtle">{{ badge[1] }}</UBadge>
        </template>
    </PageHeading>

    <UAlert v-if="license.state === 'expired'" class="mb-5" color="warning" variant="subtle" title="The license has lapsed"
        description="Paid modules are stopped until Perysee confirms the license again. Check that this server can reach Perysee, then check now." />
    <UAlert v-else-if="license.state === 'revoked'" class="mb-5" color="error" variant="subtle" title="This installation was revoked"
        description="It was revoked from the Perysee account. Create a new installation there and activate it here to use paid modules again." />
    <UAlert v-if="overLimit" class="mb-5" :color="overLimit.color" variant="subtle" :title="overLimit.title" :description="overLimit.description" />

    <UCard v-if="license.plan">
        <dl class="grid sm:grid-cols-2 gap-4 text-sm">
            <div><dt class="text-muted">Plan</dt><dd class="font-medium capitalize">{{ license.plan }}</dd></div>
            <div><dt class="text-muted">Modules covered</dt><dd>{{ license.entitlements.join(", ") || "None" }}</dd></div>
            <div v-if="license.sites !== null"><dt class="text-muted">Sites tracked by your account</dt><dd>{{ license.max_sites ? `${license.sites} / ${license.max_sites}` : license.sites }}</dd></div>
            <div><dt class="text-muted">Sites on this instance</dt><dd>{{ license.local_sites }}</dd></div>
            <div><dt class="text-muted">Valid until</dt><dd>{{ date(license.valid_until) }}</dd></div>
            <div><dt class="text-muted">Last confirmed by Perysee</dt><dd>{{ date(license.verified_at) }}</dd></div>
        </dl>
        <p class="data-note mt-4">
            Perysee confirms the license once a day, and at once when a site is added or removed; each check sends how many sites this instance tracks, nothing else about them.
            If Perysee cannot be reached, the license keeps working until {{ date(license.offline_until) }}.
            <template v-if="license.error"> Last check: {{ license.error }}</template>
        </p>
        <div class="flex flex-wrap gap-3 mt-4">
            <UButton color="neutral" variant="outline" icon="i-tabler-refresh" label="Check now" @click="refresh" />
            <UButton color="error" variant="outline" icon="i-tabler-plug-off" label="Deactivate" @click="deactivate" />
        </div>
    </UCard>

    <UCard v-else>
        <UForm :state="form" class="space-y-5" @submit="activate">
            <UFormField label="Activation key" name="key" :error="form.errors.key" description="Create an installation in your Perysee account, then paste its key here. A key works once." required>
                <UInput v-model="form.key" type="password" autocomplete="off" spellcheck="false" placeholder="pact_…" class="w-full" />
            </UFormField>
            <p class="data-note">Activating sends this instance's identifier, its address, its Perysee version and how many sites it tracks to Perysee, since plans are sold by number of sites. Nothing else about your sites or their visitors is ever sent.</p>
            <UButton type="submit" label="Activate" :loading="form.processing" />
        </UForm>
    </UCard>
</template>
