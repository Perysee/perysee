<!--
  This file is part of Perysee.

  Copyright (C) 2026 Matteo Ribardière
  SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception

  Perysee is free software: you can redistribute it and/or modify it under
  the terms of the GNU Affero General Public License version 3, with the
  Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
-->
<script>
import WorkspaceLayout from "../Components/WorkspaceLayout.vue";
export default { layout: WorkspaceLayout };
import PageHeading from "../Components/ui/PageHeading.vue";
</script>
<script setup>
import { computed, defineAsyncComponent, getCurrentInstance, onErrorCaptured, ref, watch } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { moduleHost, prepareModuleComponents } from "../module-runtime.js";
import { applyBrand } from "../branding.mjs";
import ModuleSlot from "../Components/ModuleSlot.vue";
import PageLoadError from "../Components/PageLoadError.vue";
import EmptyState from "../Components/EmptyState.vue";
import ScreenSkeleton from "../Components/ui/ScreenSkeleton.vue";
import { isChunkLoadError, reloadOnce, reportScreenError, retryDelay } from "../page-errors.mjs";
// A screen whose file could not be fetched is asked again twice (a phone that lost the network a moment), then the
// page reloads once (the files of an update); otherwise it shows an error, never a blank page.
const lazyScreen = (loader) =>
    defineAsyncComponent({
        loader,
        errorComponent: PageLoadError,
        onError(error, retry, fail, attempts) {
            const delay = retryDelay(error, attempts);
            if (delay !== null) {
                setTimeout(retry, delay);
            } else if (!(isChunkLoadError(error) && reloadOnce())) {
                console.error(error);
                fail();
            }
        },
    });
const TrafficPage = lazyScreen(() => import("../Components/TrafficPage.vue"));
const SourcesPage = lazyScreen(() => import("../Components/SourcesPage.vue"));
const CountriesPage = lazyScreen(() => import("../Components/CountriesPage.vue"));
const CampaignsPage = lazyScreen(() => import("../Components/CampaignsPage.vue"));
const EventsPage = lazyScreen(() => import("../Components/EventsPage.vue"));
const DimensionPage = lazyScreen(() => import("../Components/DimensionPage.vue"));
const SessionsPage = lazyScreen(() => import("../Components/SessionsPage.vue"));
const RealtimePage = lazyScreen(() => import("../Components/RealtimePage.vue"));
const ReportPage = lazyScreen(() => import("../Components/ReportPage.vue"));
const SiteDirectory = lazyScreen(() => import("../Components/SiteDirectory.vue"));
const DashboardPage = lazyScreen(() => import("../Components/DashboardPage.vue"));
const SiteHomePage = lazyScreen(() => import("../Components/SiteHomePage.vue"));
const SiteForm = lazyScreen(() => import("../Components/SiteForm.vue"));
const HealthPage = lazyScreen(() => import("../Components/HealthPage.vue"));
const DataStoragePage = lazyScreen(() => import("../Components/DataStoragePage.vue"));
const UpdatesPage = lazyScreen(() => import("../Components/UpdatesPage.vue"));
const ConfigurationAuditPage = lazyScreen(() => import("../Components/ConfigurationAuditPage.vue"));
const MailSettingsPage =lazyScreen(() => import("../Components/MailSettingsPage.vue"));
const LicensePage = lazyScreen(() => import("../Components/LicensePage.vue"));
const SecurityPage = lazyScreen(() => import("../Components/SecurityPage.vue"));
const SecuritySettingsPage = lazyScreen(() => import("../Components/SecuritySettingsPage.vue"));
const TwoFactorChallengePage = lazyScreen(() => import("../Components/TwoFactorChallengePage.vue"));
const AccountPage = lazyScreen(() => import("../Components/AccountPage.vue"));
const InstallerPage = lazyScreen(() => import("../Components/InstallerPage.vue"));
const TrackingPage = lazyScreen(() => import("../Components/TrackingPage.vue"));
const TrackingVerifyPage = lazyScreen(() => import("../Components/TrackingVerifyPage.vue"));
const SiteOnboardingPage = lazyScreen(() => import("../Components/SiteOnboardingPage.vue"));
const TeamPage = lazyScreen(() => import("../Components/TeamPage.vue"));
const ConnectWordPressPage = lazyScreen(() => import("../Components/ConnectWordPressPage.vue"));
const InvitationPage = lazyScreen(() => import("../Components/InvitationPage.vue"));
const ModulesPage = lazyScreen(() => import("../Components/ModulesPage.vue"));
const ModuleSettingsPage = lazyScreen(() => import("../Components/ModuleSettingsPage.vue"));
const SharingPage = lazyScreen(() => import("../Components/SharingPage.vue"));
const PixelsPage = lazyScreen(() => import("../Components/PixelsPage.vue"));
const EmailsPage = lazyScreen(() => import("../Components/EmailsPage.vue"));
const EmailLinksPage = lazyScreen(() => import("../Components/EmailLinksPage.vue"));
const ApiTokensPage = lazyScreen(() => import("../Components/ApiTokensPage.vue"));
const FunnelReportPage = lazyScreen(() => import("../Components/FunnelReportPage.vue"));
const JourneysPage = lazyScreen(() => import("../Components/JourneysPage.vue"));
const FunnelsPage =lazyScreen(() => import("../Components/FunnelsPage.vue"));
const GoalsPage = lazyScreen(() => import("../Components/GoalsPage.vue"));
const GoalReport = lazyScreen(() => import("../Components/GoalReportPage.vue"));
const EventPropertiesPage = lazyScreen(() => import("../Components/EventPropertiesPage.vue"));
const BrokenLinksPage = lazyScreen(() => import("../Components/BrokenLinksPage.vue"));
const ErrorsPage = lazyScreen(() => import("../Components/ErrorsPage.vue"));
const PerformancePage = lazyScreen(() => import("../Components/PerformancePage.vue"));
const ReadingPage = lazyScreen(() => import("../Components/ReadingPage.vue"));
const CrawlersPage = lazyScreen(() => import("../Components/CrawlersPage.vue"));
const page = usePage();
const p = computed(() => page.props);
const failedModuleFiles = ref([]);
const { app } = getCurrentInstance().appContext;
watch(
    () => p.value.modules,
    async (modules) => {
        if (modules) {
            if (modules.scripts?.length) {
                await prepareModuleComponents(app);
            }
            failedModuleFiles.value = await moduleHost.load(modules);
        }
    },
    { immediate: true },
);
watch(
    () => p.value.branding,
    (branding) => applyBrand(branding, p.value.assets?.favicon),
    { immediate: true },
);
const moduleScreen = computed(() => moduleHost.screens[p.value.screen]);
// An error while a screen renders replaces that screen with an error, until the next visit.
const screenError = ref(null);
onErrorCaptured((error) => {
    // A file fetched inside a screen (a chart) that disappeared with an update: the reload picks up the new ones.
    if (isChunkLoadError(error) && reloadOnce()) {
        return false;
    }
    console.error(error);
    screenError.value = error;
    reportScreenError(error, p.value.screen, p.value.links?.["client-errors"]);
    return false;
});
watch(
    () => page.url,
    () => (screenError.value = null),
);
// A visit that takes longer than a moment shows the skeleton of the report; a quick one never flashes it.
const waiting = ref(false);
const target = ref("");
let waitTimer = null;
const stopWaiting = () => {
    clearTimeout(waitTimer);
    waiting.value = false;
};
if (typeof window !== "undefined") {
    router.on("start", (event) => {
        if (event.detail.visit.method !== "get" || event.detail.visit.only?.length) return;
        clearTimeout(waitTimer);
        target.value = new URL(event.detail.visit.url).pathname.replace(/\/+$/, "").split("/").slice(3, 4)[0] ?? "";
        waitTimer = setTimeout(() => (waiting.value = true), 300);
    });
    router.on("finish", stopWaiting);
}
const skeletonTitle = computed(() => ({ "": "Home", overview: "Traffic" })[target.value] ?? target.value[0].toUpperCase() + target.value.slice(1));
</script>
<template>
    <template v-if="!p.auth || p.screen === 'install' || p.screen === 'connect.wordpress'">
        <ConnectWordPressPage v-if="p.screen === 'connect.wordpress'" v-bind="p" />
        <InstallerPage v-else-if="p.screen === 'install'" v-bind="p" />
        <InvitationPage v-else-if="p.screen === 'invitation'" v-bind="p" />
        <TwoFactorChallengePage v-else-if="p.screen === 'auth.two-factor'" v-bind="p" />
        <AccountPage v-else v-bind="p" />
    </template>
    <template v-else>
        <PageLoadError v-if="screenError" :error="screenError" :title="isChunkLoadError(screenError) ? undefined : 'This page could not be shown'" />
        <ScreenSkeleton v-else-if="waiting && p.period && p.siteLinks" :title="skeletonTitle" :period="p.period" :today="p.today" :site-links="p.siteLinks" />
        <template v-else-if="p.screen === 'sites.show'"
            ><TrafficPage v-if="!p.section || p.section === 'overview'" :key="p.website.id + ':overview'" v-bind="p" /><SourcesPage v-else-if="p.section === 'sources'" :key="p.website.id + ':sources'" v-bind="p" /><CountriesPage v-else-if="p.section === 'countries'" :key="p.website.id + ':countries'" v-bind="p" /><CampaignsPage v-else-if="p.section === 'campaigns'" :key="p.website.id + ':campaigns'" v-bind="p" /><EventsPage v-else-if="p.section === 'events'" :key="p.website.id + ':events'" v-bind="p" /><DimensionPage v-else-if="['pages', 'devices'].includes(p.section)" :key="p.website.id + ':' + p.section" v-bind="p" /><SessionsPage v-else-if="p.section === 'sessions'" :key="p.website.id + ':sessions'" v-bind="p" /><RealtimePage v-else-if="p.section === 'realtime'" :key="p.website.id + ':realtime'" v-bind="p" /><ReportPage
                v-else
                :key="p.website.id + ':' + (p.section || 'overview')"
                v-bind="p"
            /><ModuleSlot name="site.report.after" v-bind="p"
        /></template>
        <template v-else-if="p.screen === 'sites.home'"
            ><SiteHomePage :key="p.website.id" v-bind="p" /><ModuleSlot name="site.report.after" v-bind="p"
        /></template>
        <SiteDirectory v-else-if="p.screen === 'sites.index'" v-bind="p" />
        <template v-else-if="p.screen === 'dashboard'"
            ><DashboardPage v-bind="p" /><ModuleSlot name="dashboard.after" v-bind="p"
        /></template>
        <SiteForm
            v-else-if="p.screen === 'sites.form'"
            :key="p.website?.id || 'new'"
            v-bind="p"
        />
        <TrackingPage v-else-if="p.screen === 'sites.tracking'" v-bind="p" />
        <TrackingVerifyPage v-else-if="p.screen === 'sites.verify'" v-bind="p" />
        <SiteOnboardingPage v-else-if="p.screen === 'sites.onboarding'" :key="p.website.id" v-bind="p" />
        <SharingPage v-else-if="p.screen === 'sites.sharing'" v-bind="p" />
        <PixelsPage v-else-if="p.screen === 'pixels'" v-bind="p" />
        <EmailsPage v-else-if="p.screen === 'sites.emails'" :key="p.website.id" v-bind="p" />
        <EmailLinksPage v-else-if="p.screen === 'sites.email-links'" :key="p.website.id" v-bind="p" />
        <ApiTokensPage v-else-if="p.screen === 'sites.api-tokens'" v-bind="p" />
        <TeamPage v-else-if="p.screen === 'sites.team'" v-bind="p" />
        <InvitationPage v-else-if="p.screen === 'invitation'" v-bind="p" />
        <FunnelsPage v-else-if="p.screen === 'funnels'" v-bind="p" />
        <FunnelReportPage v-else-if="p.screen === 'funnel.report'" :key="p.funnel?.id" v-bind="p" />
        <JourneysPage v-else-if="p.screen === 'journeys'" key="journeys" v-bind="p" />
        <GoalsPage v-else-if="p.screen === 'goals'" v-bind="p" />
        <GoalReport v-else-if="p.screen === 'goal.report'" :key="p.goal?.id" v-bind="p" />
        <EventPropertiesPage v-else-if="p.screen === 'event.properties'" v-bind="p" />
        <BrokenLinksPage v-else-if="p.screen === 'sites.broken-links'" v-bind="p" />
        <ErrorsPage v-else-if="p.screen === 'sites.errors'" v-bind="p" />
        <PerformancePage v-else-if="p.screen === 'sites.performance'" v-bind="p" />
        <ReadingPage v-else-if="p.screen === 'sites.reading'" v-bind="p" />
        <CrawlersPage v-else-if="p.screen === 'sites.crawlers'" v-bind="p" />
        <HealthPage v-else-if="p.screen === 'health'" v-bind="p" />
        <DataStoragePage v-else-if="p.screen === 'settings.data'" v-bind="p" />
        <UpdatesPage v-else-if="p.screen === 'settings.updates'" v-bind="p" />
        <ConfigurationAuditPage v-else-if="p.screen === 'health.audit'" v-bind="p" />
        <MailSettingsPage v-else-if="p.screen === 'settings.mail'" v-bind="p" />
        <LicensePage v-else-if="p.screen === 'settings.license'" v-bind="p" />
        <ModulesPage v-else-if="p.screen === 'modules'" v-bind="p" />
        <ModuleSettingsPage v-else-if="p.screen === 'modules.settings'" v-bind="p" />
        <AccountPage v-else-if="p.screen === 'auth.password'" v-bind="p" />
        <SecurityPage v-else-if="p.screen === 'account.security'" v-bind="p" />
        <SecuritySettingsPage v-else-if="p.screen === 'settings.security'" v-bind="p" />
        <template v-else-if="p.screen === 'settings'"
            >
            <PageHeading>
                <template #title>General</template>
                <template #description>
                    How this instance names itself and tells time. These values come from its environment file (.env).
                </template>
            </PageHeading>
            <UCard
                ><dl class="settings-facts">
                    <div v-for="(value, label) in p.settings" :key="label">
                        <dt>{{ label }}</dt>
                        <dd>{{ value }}</dd>
                    </div>
                </dl></UCard
            ></template>
        <component
            :is="moduleScreen"
            v-else-if="p.screen.startsWith('module:') && moduleScreen"
            v-bind="p"
        />
        <EmptyState
            v-else-if="p.screen.startsWith('module:')"
            :title="failedModuleFiles.length ? 'This module could not be loaded' : 'Loading module'"
            :description="failedModuleFiles.length ? 'Its files are missing or unreachable. Disable the module from the Modules page, or check the instance logs.' : undefined"
            icon="i-tabler-puzzle"
            :actions="[]"
        />
        <EmptyState
            v-else
            :title="p.title || 'Coming soon'"
            :description="p.message"
            icon="i-tabler-clock"
            :actions="[]"
        />
    </template>
</template>
