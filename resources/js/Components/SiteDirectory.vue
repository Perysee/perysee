<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script setup>
import { siteAvatar } from "../site-avatar.mjs";
import { ref, watch } from "vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import EmptyState from "./EmptyState.vue";
const props = defineProps(["websites", "search", "roleLabels"]);
const page = usePage(),
    query = ref(props.search || "");
watch(
    () => props.search,
    (value) => {
        query.value = value || "";
    },
);
const search = () =>
    router.get(
        page.props.links["sites.index"],
        { q: query.value },
        { preserveState: true, preserveScroll: true },
    );
const columns = [
    { accessorKey: "name", header: "Website", meta: { class: { th: "w-[46%]", td: "w-[46%]" } } },
    { accessorKey: "tracking_mode", header: "Measurement", meta: { class: { th: "dir-hide-s", td: "dir-hide-s" } } },
    { id: "role", header: "Access" },
    { id: "actions", header: "", meta: { class: { th: "w-16", td: "w-16 text-right" } } },
];
</script>
<template>
    <header class="st-head">
        <div>
            <h1>{{ page.props.auth?.portal ? "Your sites" : "All sites" }}</h1>
            <p class="st-sub"><b>{{ websites.total }}</b> {{ websites.total === 1 ? "site" : "sites" }}</p>
        </div>
        <Link v-if="page.props.links['sites.create']" class="st-addbtn" :href="page.props.links['sites.create']"><UIcon name="i-tabler-plus" class="st-plus" aria-hidden="true" />Add site</Link>
    </header>
    <div class="report-panel">
        <div class="dir-toolbar">
            <form class="dir-search" @submit.prevent="search">
                <UInput
                    v-model="query"
                    icon="i-tabler-search"
                    variant="soft"
                    placeholder="Search by name or domain"
                    aria-label="Search sites"
                    class="w-full sm:w-80"
                />
                <UButton
                    v-if="query"
                    label="Clear"
                    variant="ghost"
                    color="neutral"
                    @click="
                        query = '';
                        search();
                    "
                />
            </form>
        </div>
        <UTable v-if="websites.data.length" :data="websites.data" :columns="columns">
            <template #name-cell="{ row }"
                ><div class="dir-site">
                    <span class="st-av" :class="`st-av-${row.index % 4}`" aria-hidden="true">{{ row.original.name.charAt(0).toUpperCase() }}</span>
                    <div class="dir-id">
                        <p>
                            <a class="dir-name" :href="row.original.url" @click.prevent="router.visit(row.original.url)">{{ row.original.name }}</a>
                            <span v-if="row.original.is_demo" class="dir-tag is-demo">Demonstration data</span>
                            <UButton
                                v-if="row.original.silent"
                                :to="row.original.verify_url"
                                icon="i-tabler-alert-triangle"
                                label="Silent"
                                title="No recent event: verify the installation"
                                :aria-label="'Silent: verify the installation of ' + row.original.name"
                                color="warning"
                                variant="subtle"
                                size="xs"
                            />
                        </p>
                        <small class="dir-domain">{{ row.original.domain }}</small>
                    </div>
                </div></template
            >
            <template #tracking_mode-cell="{ row }"
                ><span class="dir-mode">{{ row.original.tracking_mode === "sessions" ? "Sessions" : "Pageviews" }}</span>
                <small class="dir-domain">{{ row.original.consent_required ? "Consent required" : "Publisher assessed" }}</small></template
            >
            <template #role-cell="{ row }"><span class="dir-tag">{{ roleLabels?.[row.original.pivot?.role] ?? row.original.pivot?.role }}</span></template>
            <template #actions-cell="{ row }"
                ><UButton
                    :to="row.original.can_update ? row.original.edit_url : row.original.url"
                    :icon="row.original.can_update ? 'i-tabler-pencil' : 'i-tabler-arrow-up-right'"
                    color="neutral"
                    variant="ghost"
                    size="sm"
                    :aria-label="(row.original.can_update ? 'Edit ' : 'Open ') + row.original.name"
            /></template>
        </UTable>
        <EmptyState
            v-else
            inset
            icon="i-tabler-world"
            :title="query ? 'No matching sites' : 'Start with your first site'"
            :description="query ? 'Try another name or domain.' : 'Add a domain and connect Lueur to see real traffic.'"
            :actions="query || !page.props.links['sites.create'] ? [] : [{ label: 'Add your first site', to: page.props.links['sites.create'], icon: 'i-tabler-plus' }]"
        />
        <div v-if="websites.last_page > 1" class="dir-pages">
            <UPagination
                :page="websites.current_page"
                :total="websites.total"
                :items-per-page="websites.per_page"
                @update:page="(number) => router.get(page.props.links['sites.index'], { q: query, page: number }, { preserveScroll: true })"
            />
        </div>
    </div>
</template>
