<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed, onBeforeUnmount, ref } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { startPolling } from "../onboarding-poll.mjs";

// The guide after the creation of a site: install the tracker on the platform of the site, then wait live for the
// first event. Every step can be left for later; the guide is reopened from the site settings.
const props = defineProps(["website", "siteLinks", "snippet", "collectorRoot", "guides", "platform", "received", "statusUrl"]);
const page = usePage();

const platforms = [
    { key: "html", label: "HTML", icon: "i-tabler-code" },
    { key: "wordpress", label: "WordPress", icon: "i-tabler-brand-wordpress" },
    { key: "woocommerce", label: "WooCommerce", icon: "i-tabler-shopping-cart" },
    { key: "prestashop", label: "PrestaShop", icon: "i-tabler-building-store" },
];
const fromReport = { wordpress: "wordpress", prestashop: "prestashop" };
const platform = ref(props.platform?.woocommerce ? "woocommerce" : fromReport[props.platform?.name] ?? "html");
const step = ref("install");
const copied = ref(null);
const copyFailed = ref(false);
const status = ref(null);
const outcome = ref(props.received ? "received" : null); // null while waiting, "received" or "timeout"
let poll = null;

const guide = computed(() => page.props.docsUrl + (props.guides[platform.value === "woocommerce" ? "wordpress" : platform.value] ?? ""));
const plugin = computed(() => (platform.value === "prestashop" ? "module" : "plugin"));
const steps = computed(() => [
    { key: "site", label: "Site", done: true },
    { key: "install", label: "Install", done: step.value === "test" },
    { key: "test", label: "First event", done: outcome.value === "received" },
]);
const causeLabels = {
    domain_not_allowed: "Events came from a domain this site does not allow. Add it in the site settings, under Allowed domains.",
    unknown_site: "Events used a site identifier Perysee does not know. Copy it again from this page.",
    consent_missing: "Events were sent before consent. Lueur waits for your consent manager on this site.",
    mode_mismatch: "The measurement mode of the page differs from the site settings. Copy the snippet again.",
    invalid_payload: "Some sends were not valid. Update the plugin, or copy the snippet again.",
    quota: "The request limit was reached. Wait a minute and try again.",
    path_excluded: "The page you opened is excluded in the site settings.",
};
const refused = computed(() => (status.value?.rejections ?? []).map((rejection) => causeLabels[rejection.cause]).filter(Boolean));

async function copy(value, key) {
    try {
        await navigator.clipboard.writeText(value);
        copied.value = key;
        copyFailed.value = false;
    } catch {
        copied.value = null;
        copyFailed.value = true;
    }
}

async function check() {
    const response = await fetch(props.statusUrl, { headers: { Accept: "application/json" }, credentials: "same-origin" });
    // A refused request (the limit per minute) is skipped: the next one comes 5 seconds later.
    return response.ok ? response.json() : null;
}

function startTest() {
    step.value = "test";
    if (outcome.value === "received") return;
    outcome.value = null;
    poll?.stop();
    poll = startPolling({
        check,
        done: (answer) => answer.state !== "waiting",
        onStatus: (answer) => (status.value = answer),
        onDone: () => (outcome.value = "received"),
        onTimeout: () => (outcome.value = "timeout"),
    });
}

// "Set up my goals" opens the assistant when a module offers it, and the goals page otherwise.
function setUpGoals() {
    const event = new CustomEvent("perysee:assistant", { cancelable: true, detail: { site: props.website.id, topic: "goals" } });
    if (window.dispatchEvent(event)) router.visit(props.siteLinks.goals);
}

onBeforeUnmount(() => poll?.stop());
</script>
<template>
    <div class="page-heading">
        <div>
            <h1>Set up {{ website.name }}</h1>
            <p class="text-sm text-muted">Install Lueur on {{ website.domain }}, then check that the first visit arrives.</p>
        </div>
        <UButton v-if="outcome !== 'received'" :to="siteLinks.show" color="neutral" variant="ghost" label="I'll do it later" />
    </div>
    <ol class="mb-6 flex flex-wrap gap-2 text-sm" aria-label="Steps">
        <li v-for="(item, index) in steps" :key="item.key" class="flex items-center gap-2" :aria-current="step === item.key ? 'step' : undefined">
            <UBadge :color="item.done ? 'success' : step === item.key ? 'primary' : 'neutral'" :variant="step === item.key ? 'solid' : 'subtle'">{{ index + 1 }}. {{ item.label }}</UBadge>
        </li>
    </ol>

    <UCard v-if="step === 'install'">
        <template #header><h2 class="text-sm font-medium">Where does {{ website.domain }} run?</h2></template>
        <div class="flex flex-wrap gap-2 mb-6" role="radiogroup" aria-label="Platform">
            <UButton
                v-for="item in platforms"
                :key="item.key"
                role="radio"
                :aria-checked="platform === item.key"
                :icon="item.icon"
                :label="item.label"
                :color="platform === item.key ? 'primary' : 'neutral'"
                :variant="platform === item.key ? 'solid' : 'outline'"
                @click="platform = item.key"
            />
        </div>
        <p v-if="copyFailed" role="alert" class="text-sm text-warning mb-3">Copy unavailable. Select the text and copy it manually.</p>

        <div v-if="platform === 'html'" data-platform="html">
            <p class="text-sm text-muted mb-3">Paste this script in the <code>&lt;head&gt;</code> of every page you want to measure, or in the header template of your site.</p>
            <pre class="code-block code-wrap select-all" tabindex="0" aria-label="Tracking snippet"><code>{{ snippet }}</code></pre>
            <UButton class="mt-3" :icon="copied === 'snippet' ? 'i-tabler-check' : 'i-tabler-copy'" :label="copied === 'snippet' ? 'Copied' : 'Copy snippet'" color="neutral" variant="outline" size="sm" @click="copy(snippet, 'snippet')" />
            <p v-if="website.consent_required" class="data-note mt-4">This site waits for consent: connect your consent manager so that it calls <code>window.lueur.push(['consent', true])</code>.</p>
        </div>

        <div v-else :data-platform="platform">
            <ol class="list-decimal space-y-3 pl-5 text-sm">
                <li>
                    Download the Perysee {{ plugin }} (<code>perysee.zip</code>) from
                    <ULink :href="guide" target="_blank" rel="noopener" class="underline">the installation guide</ULink>.
                </li>
                <li v-if="platform === 'prestashop'">In the PrestaShop back office, open Modules, Module Manager, Upload a module, and choose the file.</li>
                <li v-else>In WordPress, open Plugins, Add New, Upload Plugin, choose the file, then activate it.</li>
                <li>
                    {{ platform === "prestashop" ? "Open the settings of the module" : "Open Settings, Perysee" }} and enter these two values:
                    <dl class="mt-3 grid gap-3 sm:grid-cols-[auto_1fr_auto] sm:items-center">
                        <dt class="text-muted">Address of Perysee</dt>
                        <dd><code class="select-all">{{ collectorRoot }}</code></dd>
                        <dd><UButton :icon="copied === 'address' ? 'i-tabler-check' : 'i-tabler-copy'" :label="copied === 'address' ? 'Copied' : 'Copy'" color="neutral" variant="ghost" size="xs" @click="copy(collectorRoot, 'address')" /></dd>
                        <dt class="text-muted">Site identifier</dt>
                        <dd><code class="select-all">{{ website.public_id }}</code></dd>
                        <dd><UButton :icon="copied === 'site' ? 'i-tabler-check' : 'i-tabler-copy'" :label="copied === 'site' ? 'Copied' : 'Copy'" color="neutral" variant="ghost" size="xs" @click="copy(website.public_id, 'site')" /></dd>
                    </dl>
                </li>
                <li v-if="platform === 'woocommerce'" data-sales>Under <strong>WooCommerce sales</strong>, on the same page, turn on the Sales option (purchases, carts and checkouts) and save.</li>
                <li v-if="platform === 'prestashop'">The module sends purchases, carts and checkouts on its own. Add your office address under Addresses not counted.</li>
                <li>Save. The {{ plugin }} checks the connection and adds Lueur to every public page, with the settings of this site.</li>
            </ol>
        </div>

        <div class="flex flex-wrap gap-2 mt-6">
            <UButton icon="i-tabler-player-play" label="I installed it: test now" @click="startTest" />
        </div>
    </UCard>

    <UCard v-else>
        <template #header><h2 class="text-sm font-medium">First event</h2></template>
        <div v-if="outcome === 'received'" role="status" data-outcome="received">
            <UAlert color="success" variant="subtle" icon="i-tabler-circle-check" title="Perysee receives the visits of this site" :description="status?.last_event ? `Last: ${status.last_event.type} on ${status.last_event.path}` : 'Your figures appear within a few minutes.'" />
            <p v-if="status?.platform" class="data-note mt-3">Perysee {{ status.platform.name === "prestashop" ? "module" : "plugin" }} {{ status.platform.version }} for {{ status.platform.name === "prestashop" ? "PrestaShop" : "WordPress" }} detected.</p>
            <div class="flex flex-wrap gap-2 mt-5">
                <UButton :to="siteLinks.show" icon="i-tabler-chart-line" label="See my statistics" />
                <UButton icon="i-tabler-target" label="Set up my goals" color="neutral" variant="outline" @click="setUpGoals" />
            </div>
        </div>
        <div v-else-if="outcome === 'timeout'" data-outcome="timeout">
            <UAlert color="warning" variant="subtle" icon="i-tabler-alert-triangle" title="No event in 2 minutes" description="Open a page of your site in a private window, then try again. The usual causes:" />
            <ul class="mt-4 list-disc space-y-2 pl-5 text-sm">
                <li v-for="reason in refused" :key="reason">{{ reason }}</li>
                <li>An ad blocker in your browser stops the tracker: try a private window without extensions, or another browser.</li>
                <li>A cache plugin or the cache of your host still serves the pages without Lueur: empty it.</li>
                <li>The page was opened on a domain this site does not allow: check Primary domain and Allowed domains in the site settings.</li>
            </ul>
            <div class="flex flex-wrap gap-2 mt-5">
                <UButton icon="i-tabler-refresh" label="Try again" @click="startTest" />
                <UButton v-if="siteLinks.verify" :to="siteLinks.verify" icon="i-tabler-checkup-list" label="Installation check" color="neutral" variant="outline" />
                <UButton color="neutral" variant="ghost" label="Back to the instructions" @click="step = 'install'" />
            </div>
        </div>
        <div v-else role="status" aria-live="polite" data-outcome="waiting">
            <p class="flex items-center gap-2 text-sm"><UIcon name="i-tabler-loader-2" class="animate-spin" aria-hidden="true" /> Waiting for the first event…</p>
            <p class="data-note mt-2">Open <ULink :href="`https://${website.domain}`" target="_blank" rel="noopener" class="underline">{{ website.domain }}</ULink> in another tab. This page checks every 5 seconds, for 2 minutes.</p>
            <UButton class="mt-5" color="neutral" variant="ghost" label="Back to the instructions" @click="step = 'install'" />
        </div>
    </UCard>
</template>
