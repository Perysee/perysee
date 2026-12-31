<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { ref } from "vue";
import Pery from "./Pery.vue";
import SectionTitle from "./SectionTitle.vue";

// The home of a site that has not received a view yet: how to install the script, what remains to do, an empty chart.
// `part` picks the main column or the side one.
defineProps({ part: { type: String, required: true }, snippet: { type: Object, required: true }, steps: { type: Object, required: true } });
const copied = ref(false);
async function copy(code) {
    try {
        await navigator.clipboard.writeText(code);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch {
        copied.value = false;
    }
}
</script>
<template>
    <template v-if="part === 'main'">
        <section class="gs-intro">
            <h2>Waiting for your first visit</h2>
            <p>Paste this script in the &lt;head&gt; of every page you want to measure. This screen fills itself as soon as one view arrives.</p>
            <pre class="snippet">{{ snippet.code }}</pre>
            <div class="gs-actions">
                <UButton size="lg" @click="copy(snippet.code)">{{ copied ? "Copied" : "Copy snippet" }}</UButton>
                <UButton color="neutral" variant="outline" size="lg" external :to="snippet.setup_url">Check my site</UButton>
                <span class="sr-only" role="status">{{ copied ? "Snippet copied to the clipboard" : "" }}</span>
            </div>
        </section>
        <section class="sect gs-empty" aria-label="Pageviews per day">
            <SectionTitle title="Pageviews per day" meta="nothing yet" />
            <svg viewBox="0 0 100 40" preserveAspectRatio="none" aria-hidden="true">
                <line v-for="y in [0, 13, 26]" :key="y" x1="0" x2="100" :y1="y" :y2="y" class="gs-grid" vector-effect="non-scaling-stroke" />
                <line x1="0" x2="100" y1="39" y2="39" class="gs-flat" vector-effect="non-scaling-stroke" />
            </svg>
            <Pery pose="asleep" :size="104" />
            <i class="gs-dot" aria-hidden="true" />
        </section>
    </template>
    <template v-else>
        <section class="sect is-first" aria-label="Getting started">
            <SectionTitle title="Getting started" :meta="`${steps.done} of ${steps.total}`" />
            <ul class="gs-steps">
                <li v-for="step in steps.steps" :key="step.key" :class="{ 'is-done': step.done }">
                    <i aria-hidden="true"><svg v-if="step.done" viewBox="0 0 10 10" width="10" height="10"><path d="M2 5.2 4.2 7.4 8 3" fill="none" stroke="currentColor" stroke-width="1.6" /></svg></i>
                    <span>{{ step.label }}</span><span v-if="step.done" class="sr-only"> (done)</span>
                </li>
            </ul>
        </section>
        <section class="sect" aria-label="Using a CMS">
            <SectionTitle title="Using a CMS?" />
            <p class="gs-cms">The WordPress and PrestaShop modules install the script for you.</p>
            <UButton color="neutral" variant="outline" size="sm" external :to="snippet.guide_url">Open the guide</UButton>
        </section>
    </template>
</template>
