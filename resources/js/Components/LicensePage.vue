<script setup>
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
const activate = () => form.post(url.value, { preserveScroll: true, onSuccess: () => form.reset() });
const refresh = () => router.post(page.props.links["settings.license.refresh"], {}, { preserveScroll: true });
const deactivate = () => {
    if (confirm("Deactivate the license of this instance? Paid modules stop until a license is activated again. No data is deleted.")) {
        router.delete(url.value, { preserveScroll: true });
    }
};
</script>
<template>
    <div class="page-heading">
        <div>
            <h1>License</h1>
            <p class="text-sm text-muted">Links this instance to your Perysee account for the modules of your plan. Collection and your data never depend on it.</p>
        </div>
        <UBadge :color="badge[0]" variant="subtle">{{ badge[1] }}</UBadge>
    </div>

    <UAlert v-if="license.state === 'expired'" class="mb-5" color="warning" variant="subtle" title="The license has lapsed"
        description="Paid modules are stopped until Perysee confirms the license again. Check that this server can reach Perysee, then check now." />
    <UAlert v-else-if="license.state === 'revoked'" class="mb-5" color="error" variant="subtle" title="This installation was revoked"
        description="It was revoked from the Perysee account. Create a new installation there and activate it here to use paid modules again." />
    <UAlert v-if="license.over_limit" class="mb-5" color="warning" variant="subtle" title="Over the number of sites of the account"
        description="Your account has more active installations than its plan allows, so this one only has the free features." />

    <UCard v-if="license.plan">
        <dl class="grid sm:grid-cols-2 gap-4 text-sm">
            <div><dt class="text-muted">Plan</dt><dd class="font-medium capitalize">{{ license.plan }}</dd></div>
            <div><dt class="text-muted">Modules covered</dt><dd>{{ license.entitlements.join(", ") || "None" }}</dd></div>
            <div><dt class="text-muted">Valid until</dt><dd>{{ date(license.valid_until) }}</dd></div>
            <div><dt class="text-muted">Last confirmed by Perysee</dt><dd>{{ date(license.verified_at) }}</dd></div>
        </dl>
        <p class="data-note mt-4">
            Perysee confirms the license once a day. If it cannot be reached, the license keeps working until {{ date(license.offline_until) }}.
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
            <p class="data-note">Activating sends this instance's identifier, its address and its Perysee version to Perysee. Nothing about your sites or their visitors is ever sent.</p>
            <UButton type="submit" label="Activate" :loading="form.processing" />
        </UForm>
    </UCard>
</template>
