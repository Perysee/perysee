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
import Pery from "./ui/Pery.vue";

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
    { key: "site", label: "Add your site", done: true },
    { key: "install", label: "Install the script", done: step.value === "test" },
    { key: "test", label: "Check the first view", done: outcome.value === "received" },
]);
const causeLabels = {
    domain_not_allowed: "Events came from a domain this site does not allow. Add it in the site settings, under Allowed domains.",
    unknown_site: "Events used a site identifier Perysee does not know. Copy it again from this page.",
    consent_missing: "Events were sent before consent. Lueur waits for your consent manager on this site.",
    mode_mismatch: "The measurement mode of the page differs from the site settings. Copy the snippet again.",
    invalid_payload: "Some sends were not valid. Update the plugin, or copy the snippet again.",
    quota: "The request limit was reached. Wait a minute and try again.",
    referrer_blocked: "The page you came from is in the blocked referrers of this site.",
    path_excluded: "The page you opened is excluded in the site settings.",
    bot: "The request came from a robot or an automated browser, which is not counted.",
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
    <header class="border-b border-(--line) px-5 sm:px-10 pt-7 pb-5">
        <ol aria-label="Steps" class="grid grid-cols-3 gap-3.5">
            <li v-for="(item, index) in steps" :key="item.key" :aria-current="step === item.key ? 'step' : undefined" class="text-[15px] leading-6" :class="step === item.key ? 'font-semibold text-(--text)' : 'text-(--dim)'">
                <span aria-hidden="true" class="block h-1 rounded-[2px] mb-3.5" :class="item.done || step === item.key ? 'bg-(--blue)' : 'bg-(--line)'" />
                {{ index + 1 }}. {{ item.label }}
            </li>
        </ol>
    </header>

    <template v-if="step === 'install'">
        <div class="onb-body">
            <h1>Install the script on {{ website.domain }}</h1>
            <p class="onb-sub">How is your site built?</p>
            <URadioGroup v-model="platform" variant="card" indicator="hidden" orientation="horizontal" value-key="key" aria-label="Platform" :items="platforms.map((item) => ({ ...item, description: item.key === 'html' ? 'Paste one script' : item.key === 'prestashop' ? 'Upload a module' : 'Upload a plugin' }))" :ui="{ fieldset: 'grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6', item: 'rounded-2xl' }" />
            <p v-if="copyFailed" role="alert" class="text-sm text-warning mb-3">Copy unavailable. Select the text and copy it manually.</p>

            <div v-if="platform === 'html'" data-platform="html">
                <pre class="snippet select-all" tabindex="0" aria-label="Tracking snippet">{{ snippet }}</pre>
                <p class="onb-hint">Paste it in the &lt;head&gt; of every page, or in your header template.</p>
                <p v-if="website.consent_required" class="onb-hint">This site waits for consent: connect your consent manager so that it calls <code>window.lueur.push(['consent', true])</code>.</p>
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
        </div>
        <footer class="onb-foot">
            <a v-if="outcome !== 'received'" :href="siteLinks.show" class="onb-later">I'll do it later</a><span v-else />
            <div>
                <UButton color="neutral" variant="outline" size="lg" v-if="platform === 'html'" @click="copy(snippet, 'snippet')">{{ copied === "snippet" ? "Copied" : "Copy snippet" }}</UButton>
                <UButton size="lg" @click="startTest">Check installation</UButton>
            </div>
        </footer>
    </template>

    <template v-else>
        <div class="onb-body">
            <h1>First event</h1>
            <div v-if="outcome === 'received'" class="onb-received" role="status" data-outcome="received">
                <Pery pose="happy" :size="88" />
                <UAlert color="success" variant="subtle" icon="i-tabler-circle-check" title="Perysee receives the visits of this site" :description="status?.last_event ? `Last: ${status.last_event.type} on ${status.last_event.path}` : 'Your figures start filling in.'" />
                <p v-if="status?.platform" class="data-note mt-3">Perysee {{ status.platform.name === "prestashop" ? "module" : "plugin" }} {{ status.platform.version }} for {{ status.platform.name === "prestashop" ? "PrestaShop" : "WordPress" }}</p>
            </div>
            <div v-else-if="outcome === 'timeout'" data-outcome="timeout">
                <UAlert color="warning" variant="subtle" icon="i-tabler-alert-triangle" title="No event in 2 minutes" description="Open a page of your site in a private window, then try again. The usual causes:" />
                <ul class="mt-4 list-disc space-y-2 pl-5 text-sm">
                    <li v-for="reason in refused" :key="reason">{{ reason }}</li>
                    <li>An ad blocker in your browser stops the tracker: try a private window without extensions, or another browser.</li>
                    <li>A cache plugin or the cache of your host still serves the pages without Lueur: empty it.</li>
                    <li>The page was opened on a domain this site does not allow: check Primary domain and Allowed domains in the site settings.</li>
                </ul>
            </div>
            <div v-else role="status" aria-live="polite" data-outcome="waiting">
                <p class="flex items-center gap-2 text-sm"><UIcon name="i-tabler-loader-2" class="animate-spin" aria-hidden="true" /> Waiting for the first event…</p>
                <p class="data-note mt-2">Open <ULink :href="`https://${website.domain}`" target="_blank" rel="noopener" class="underline">{{ website.domain }}</ULink> in another tab. This page checks every 5 seconds, for 2 minutes.</p>
            </div>
        </div>
        <footer class="onb-foot">
            <UButton color="neutral" variant="ghost" @click="step = 'install'">Back to the instructions</UButton>
            <div v-if="outcome === 'received'"><UButton color="neutral" variant="outline" size="lg" @click="setUpGoals">Set up my goals</UButton><UButton size="lg" external :to="siteLinks.show">See my statistics</UButton></div>
            <div v-else-if="outcome === 'timeout'"><UButton color="neutral" variant="outline" size="lg" v-if="siteLinks.verify" external :to="siteLinks.verify">Installation check</UButton><UButton size="lg" @click="startTest">Try again</UButton></div>
            <span v-else />
        </footer>
    </template>
</template>
