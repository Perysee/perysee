<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { computed } from "vue";
import { useForm, usePage } from "@inertiajs/vue3";
import { channelRows, windowLabel } from "../automatic-updates.mjs";

// Which new versions install alone (the Core and the modules installed from the catalog), when, and who else is told.
const props = defineProps(["settings"]);
const page = usePage();
const modes = [
    { value: "off", label: "Off", description: "Nothing installs alone. Administrators are still told about new versions." },
    { value: "patch", label: "Fixes only", description: "Versions that only fix problems, such as 0.21.1 after 0.21.0." },
    { value: "minor", label: "Fixes and new features", description: "Also versions such as 0.22.0. Never a new major version." },
];
const hours = Array.from({ length: 24 }, (_, hour) => ({ value: hour, label: windowLabel(hour, props.settings.window_hours) }));
const form = useForm({
    mode: props.settings.mode,
    hour: props.settings.hour,
    channels: channelRows(props.settings.channels_available, props.settings.channels),
});
const submit = () =>
    form
        .transform((data) => ({ ...data, channels: data.channels.filter((row) => row.on).map((row) => ({ key: row.key, target: row.target })) }))
        .put(page.props.links["settings.updates.policy"], { preserveScroll: true });
const automaticModules = computed(() => (props.settings.modules ?? []).filter((module) => module.catalog));
</script>
<template>
    <UCard class="mb-6">
        <template #header>
            <h2 class="text-sm font-medium">Automatic updates</h2>
        </template>
        <UAlert
            v-if="settings.image"
            class="mb-4"
            color="neutral"
            variant="subtle"
            description="This instance runs from a Docker image: the Core is updated with its image, never in place. Modules from the catalog still follow this setting."
        />
        <UAlert
            v-if="settings.forced"
            class="mb-4"
            color="neutral"
            variant="subtle"
            :description="`PERYSEE_AUTO_UPDATE sets the mode on this instance (${settings.mode}).`"
        />
        <UForm :state="form" class="space-y-5" @submit="submit">
            <UFormField label="Install alone" name="mode" :error="form.errors.mode">
                <URadioGroup v-model="form.mode" :items="modes" :disabled="settings.forced" />
            </UFormField>
            <UFormField label="Update window" name="hour" :error="form.errors.hour" help="Updates start in this window, in the time zone of the scheduler. The site is unavailable for the minute or two an update of the Core takes.">
                <USelect v-model="form.hour" :items="hours" class="w-64" />
            </UFormField>
            <UFormField label="Also tell" name="channels" help="Every administrator is told by e-mail when this instance can send e-mail. Add other addresses or channels here.">
                <div class="space-y-2">
                    <div v-for="(row, index) in form.channels" :key="row.key + index" class="flex flex-wrap items-center gap-3">
                        <UCheckbox v-model="row.on" :label="row.label" class="w-40" />
                        <UInput
                            v-if="row.on"
                            v-model="row.target"
                            :placeholder="row.key === 'core.mail' ? 'ops@example.com' : 'Target of this channel'"
                            :aria-label="`Target for ${row.label}`"
                            class="w-72"
                        />
                        <p v-if="form.errors[`channels.${index}.target`]" class="text-xs text-error">{{ form.errors[`channels.${index}.target`] }}</p>
                    </div>
                </div>
            </UFormField>
            <p v-if="automaticModules.length" class="data-note">
                Waiting for the next window:
                {{ automaticModules.map((module) => `${module.name} ${module.to}`).join(", ") }}.
            </p>
            <p class="data-note">
                A version that fails is restored from its backup and never tried again alone. A module that cannot be enabled
                after its update stays disabled, and the administrators are told.
            </p>
            <UButton type="submit" label="Save" :loading="form.processing" />
        </UForm>
    </UCard>
</template>
