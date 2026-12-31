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
import { computed, ref } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { initials } from "../site-avatar.mjs";
const props = defineProps([
    "website",
    "siteLinks",
    "canManage",
    "members",
    "invitations",
    "inviteUrl",
    "leaveUrl",
    "invitationLink",
    "invitationEmail",
    "roles",
    "errors",
]);
// The roles come from the server (App\Support\SiteRole), each with the sentence that says what it allows.
const roles = computed(() => (props.roles ?? []).map((role) => ({ value: role.value, label: role.label, description: role.description })));
const roleLabel = (value) => roles.value.find((role) => role.value === value)?.label ?? value;
const invite = useForm({ email: "", role: "viewer" });
const inviteRole = computed(() => roles.value.find((role) => role.value === invite.role));
const copied = ref(false);
const copyFailed = ref(false);
const owners = computed(() => props.members.filter((member) => member.role === "owner").length);
const sendInvite = async () => {
    if (invite.role === "owner" && !(await confirmAction({ title: "Invite as owner?", description: "An owner can invite people, change roles and delete the site.", confirmLabel: "Invite as owner" }))) return;
    invite.post(props.inviteUrl, { preserveScroll: true, onSuccess: () => invite.reset("email") });
};
const changeRole = async (member, role) => {
    if (role === "owner" && !(await confirmAction({ title: `Make ${member.name} an owner of ${props.website.name}?`, description: "An owner can invite people, change roles and delete the site.", confirmLabel: "Make owner" }))) return;
    router.put(member.update_url, { role }, { preserveScroll: true });
};
const remove = async (member) => {
    if (await confirmAction({ title: `Remove ${member.name} from ${props.website.name}?`, confirmLabel: "Remove", danger: true })) router.delete(member.remove_url, { preserveScroll: true });
};
const leave = async () => {
    if (await confirmAction({ title: `Leave ${props.website.name}?`, description: "You will lose access to its reports.", confirmLabel: "Leave", danger: true })) router.delete(props.leaveUrl);
};
const resend = (invitation) => router.post(invitation.resend_url, {}, { preserveScroll: true });
const revoke = async (invitation) => {
    if (await confirmAction({ title: `Revoke the invitation sent to ${invitation.email}?`, confirmLabel: "Revoke", danger: true })) router.delete(invitation.revoke_url, { preserveScroll: true });
};
async function copy() {
    try {
        await navigator.clipboard.writeText(props.invitationLink);
        copied.value = true;
        copyFailed.value = false;
    } catch {
        copied.value = false;
        copyFailed.value = true;
    }
}
const day = (iso) => new Date(iso).toLocaleDateString(undefined, { dateStyle: "medium" });
import PageHeading from "./ui/PageHeading.vue";
const sectionUi = { root: "rounded-none border-b border-default", container: "block p-6 sm:p-6", wrapper: "items-stretch" };
</script>
<template>
    <div class="team-page">
    <PageHeading>
        <template #title>Team</template>
        <template #description>
            Who can see the reports of {{ website.domain }}.
        </template>
    </PageHeading>
    <UAlert v-if="errors?.member" color="error" variant="soft" :description="errors.member" class="mb-5" role="alert" />
    <UAlert
        v-if="invitationLink"
        class="mb-5"
        color="success"
        variant="soft"
        icon="i-tabler-link"
        :title="'Invitation for ' + invitationEmail"
        description="Send this link to the person. It works once, expires in 7 days and is shown only now."
    >
        <template #actions>
            <UButton :icon="copied ? 'i-tabler-check' : 'i-tabler-copy'" :label="copied ? 'Copied' : 'Copy link'" color="neutral" variant="outline" size="sm" @click="copy" />
        </template>
        <template #description>
            <p class="mb-2">Send this link to the person. It works once, expires in 7 days and is shown only now.</p>
            <p v-if="copyFailed" role="alert" class="text-warning mb-2">Copy unavailable. Select the link and copy it manually.</p>
            <code class="block break-all select-all text-xs" tabindex="0">{{ invitationLink }}</code>
        </template>
    </UAlert>
    <UPageCard as="section" variant="naked" :ui="sectionUi" aria-labelledby="team-members">
        <div class="settings-section-head flex items-center">
            <h2 id="team-members">Members</h2>
            <span class="tabular-nums">{{ members.length }} {{ members.length === 1 ? "person" : "people" }}</span>
        </div>
        <ul class="settings-rows">
            <li v-for="member in members" :key="member.id">
                <div class="flex min-w-0 items-center gap-3">
                    <UAvatar :alt="member.name" :text="initials(member.name)" size="md" />
                    <div class="min-w-0">
                        <p class="text-sm font-medium truncate">{{ member.name }}<span v-if="member.you" class="text-muted font-normal"> (you)</span></p>
                        <p class="text-xs text-muted truncate">{{ member.email }}</p>
                    </div>
                </div>
                <div v-if="canManage" class="flex items-center gap-2">
                    <USelect
                        :model-value="member.role"
                        :items="roles"
                        :aria-label="'Role of ' + member.name"
                        :disabled="member.role === 'owner' && owners < 2"
                        size="sm"
                        @update:model-value="(role) => changeRole(member, role)"
                    />
                    <UButton label="Remove" icon="i-tabler-trash" :aria-label="'Remove ' + member.name" color="error" variant="ghost" size="sm" :disabled="member.role === 'owner' && owners < 2" @click="remove(member)" />
                </div>
                <UBadge v-else :label="roleLabel(member.role)" variant="subtle" color="neutral" />
            </li>
        </ul>
    </UPageCard>
    <template v-if="canManage">
        <UPageCard as="section" variant="naked" :ui="sectionUi" aria-labelledby="team-invite">
            <div class="settings-section-head flex items-center"><h2 id="team-invite">Invite someone</h2></div>
            <UForm :state="invite" class="grid sm:grid-cols-[1fr_auto_auto] gap-3 items-end mt-4" @submit="sendInvite">
                <UFormField label="Email" name="email" :error="invite.errors.email" required>
                    <UInput v-model="invite.email" type="email" autocomplete="off" class="w-full" />
                </UFormField>
                <UFormField label="Role" name="role" :error="invite.errors.role">
                    <USelect v-model="invite.role" :items="roles" />
                </UFormField>
                <UButton type="submit" label="Send invitation" :loading="invite.processing" />
            </UForm>
            <p v-if="inviteRole" class="text-sm text-muted mt-3">{{ inviteRole.label }}: {{ inviteRole.description }}</p>
            <ul class="data-note mt-3 space-y-1">
                <li v-for="role in roles" :key="role.value"><strong>{{ role.label }}</strong>: {{ role.description }}</li>
            </ul>
            <p class="data-note mt-3">Invitations are e-mailed through the server set up under Settings, Mail (or in .env). Without one, you get a link to send yourself.</p>
        </UPageCard>
        <UPageCard as="section" v-if="invitations.length" variant="naked" :ui="sectionUi" aria-labelledby="team-pending">
            <div class="settings-section-head flex items-center">
                <h2 id="team-pending">Pending invitations</h2>
                <span class="tabular-nums">{{ invitations.length }}</span>
            </div>
            <ul class="settings-rows">
                <li v-for="invitation in invitations" :key="invitation.id">
                    <div class="min-w-0">
                        <p class="text-sm font-medium truncate">{{ invitation.email }}</p>
                        <p class="text-xs text-muted">
                            <span>{{ roleLabel(invitation.role) }}</span>, expires {{ day(invitation.expires_at) }}<span v-if="invitation.sent">, e-mailed</span>
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <UButton label="Resend" color="neutral" variant="outline" size="sm" @click="resend(invitation)" />
                        <UButton label="Revoke" icon="i-tabler-trash" color="error" variant="ghost" size="sm" @click="revoke(invitation)" />
                    </div>
                </li>
            </ul>
        </UPageCard>
    </template>
    <div class="settings-danger">
        <p>Leaving removes your access to {{ website.domain }}. An owner can invite you again.</p>
        <UButton label="Leave site" color="error" variant="outline" size="sm" @click="leave" />
    </div>
    </div>
</template>
