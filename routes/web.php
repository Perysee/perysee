<?php

/**
 * This file is part of Perysee.
 *
 * Copyright (C) 2026 Matteo Ribardière
 * SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception
 *
 * Perysee is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3, with the
 * Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
 */

use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrokenLinkController;
use App\Http\Controllers\ClientErrorController;
use App\Http\Controllers\ConfigurationAuditController;
use App\Http\Controllers\ConnectController;
use App\Http\Controllers\CrawlerController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\EventPropertyController;
use App\Http\Controllers\FunnelController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\InstallationController;
use App\Http\Controllers\InstanceHealthController;
use App\Http\Controllers\InstanceSecurityController;
use App\Http\Controllers\InstanceUpdateController;
use App\Http\Controllers\InvitationAcceptanceController;
use App\Http\Controllers\JsErrorController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\MailSettingsController;
use App\Http\Controllers\ModuleAssetController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\PixelController;
use App\Http\Controllers\ReadingController;
use App\Http\Controllers\ShareLinkController;
use App\Http\Controllers\SiteFaviconController;
use App\Http\Controllers\SiteHomeController;
use App\Http\Controllers\SiteInvitationController;
use App\Http\Controllers\SiteMemberController;
use App\Http\Controllers\SiteOnboardingController;
use App\Http\Controllers\TrackingCheckController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\ThrottleInvitationLinks;
use App\Installation\InstallationState;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(! app(InstallationState::class)->isLocked() ? 'install' : (auth()->check() ? 'sites.index' : 'login')))->name('home');
Route::get('/install', [InstallationController::class, 'show'])->name('install');
Route::post('/install/unlock', [InstallationController::class, 'unlock'])->name('install.unlock');
Route::post('/install/database', [InstallationController::class, 'database'])->name('install.database');
Route::post('/install/administrator', [InstallationController::class, 'administrator'])->name('install.administrator');
Route::middleware(EnsureInstalled::class)->group(function (): void {
    Route::middleware(ThrottleInvitationLinks::class)->group(function (): void {
        Route::get('/invitations/{token}', [InvitationAcceptanceController::class, 'show'])->name('invitations.show');
        Route::post('/invitations/{token}', [InvitationAcceptanceController::class, 'accept'])->name('invitations.accept');
    });
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [AuthController::class, 'create'])->name('login');
        Route::post('/login', [AuthController::class, 'store'])->name('login.store');
        // two-factor: the second step of a sign-in (the visitor is still a guest here)
        Route::get('/login/two-factor', [TwoFactorChallengeController::class, 'show'])->name('login.two-factor');
        Route::post('/login/two-factor', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:two-factor-challenge')->name('login.two-factor.store');
    });
    Route::middleware(['auth', RequireTwoFactor::class])->group(function (): void {
        Route::post('/client-errors', [ClientErrorController::class, 'store'])->middleware('throttle:client-errors')->name('client-errors');
        Route::get('/dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');
        Route::get('/pixels', [PixelController::class, 'workspace'])->name('pixels');
        Route::get('/modules/{module}/assets/{file}', ModuleAssetController::class)->where('file', '[A-Za-z0-9_.-]+')->name('modules.assets');
        Route::get('/health', [InstanceHealthController::class, 'show'])->name('health');
        Route::get('/health/audit', [ConfigurationAuditController::class, 'show'])->name('health.audit');
        Route::put('/health', [InstanceHealthController::class, 'update'])->name('health.update');
        Route::put('/health/storage', [InstanceHealthController::class, 'storage'])->name('health.storage');
        Route::put('/health/storage/budget', [InstanceHealthController::class, 'budget'])->name('health.storage.budget');
        Route::put('/health/storage/agreement', [InstanceHealthController::class, 'agree'])->name('health.storage.agreement');
        Route::get('/api/instance/health', [InstanceHealthController::class, 'api'])->name('health.api');
        Route::post('/health/geolocation', [InstanceHealthController::class, 'importGeolocation'])->name('health.geolocation');
        Route::post('/health/updates/check', [InstanceUpdateController::class, 'check'])->middleware('throttle:instance-updates')->name('health.updates.check');
        Route::post('/health/updates', [InstanceUpdateController::class, 'request'])->middleware('throttle:instance-updates')->name('health.updates.request');
        Route::delete('/health/updates', [InstanceUpdateController::class, 'cancel'])->name('health.updates.cancel');
        Route::put('/settings/updates/policy', [InstanceUpdateController::class, 'policy'])->middleware('throttle:instance-updates')->name('settings.updates.policy');
        Route::get('/connect/wordpress', [ConnectController::class, 'show'])->name('connect.wordpress');
        Route::post('/connect/wordpress', [ConnectController::class, 'approve'])->name('connect.wordpress.approve');
        Route::get('/api/sites/{website}/filter-options', [AnalyticsController::class, 'filterOptions'])->name('sites.filter-options');
        Route::get('/api/sites/{website}/events/recent', [AnalyticsController::class, 'api'])->defaults('report', 'recent')->name('sites.api.recent');
        Route::get('/api/sites/{website}/{report}', [AnalyticsController::class, 'api'])->whereIn('report', ['overview', 'timeseries', 'dimensions', 'recent'])->name('sites.api');
        Route::get('/sites/{website}/funnels', [FunnelController::class, 'index'])->name('sites.funnels.index');
        Route::post('/sites/{website}/funnels', [FunnelController::class, 'store'])->name('sites.funnels.store');
        Route::post('/sites/{website}/funnels/{funnel}/calculate', [FunnelController::class, 'calculate'])->middleware('throttle:journey-reports')->name('sites.funnels.calculate');
        Route::post('/sites/{website}/journeys/calculate', [FunnelController::class, 'calculate'])->middleware('throttle:journey-reports')->name('sites.journeys.calculate');
        Route::get('/sites/{website}/funnels/{funnel}', [FunnelController::class, 'show'])->name('sites.funnels.show');
        Route::put('/sites/{website}/funnels/{funnel}', [FunnelController::class, 'update'])->name('sites.funnels.update');
        Route::delete('/sites/{website}/funnels/{funnel}', [FunnelController::class, 'archive'])->name('sites.funnels.archive');
        Route::get('/sites/{website}/journeys', [FunnelController::class, 'journeys'])->middleware('throttle:journey-pages')->name('sites.journeys');
        Route::get('/api/sites/{website}/journey-reports/{report}', [FunnelController::class, 'status'])->name('sites.journeys.status');
        Route::get('/sites/{website}/journey-reports/{report}/export', [FunnelController::class, 'export'])->name('sites.journeys.export');
        Route::get('/sites/{website}/goals', [GoalController::class, 'index'])->name('sites.goals.index');
        Route::post('/sites/{website}/goals', [GoalController::class, 'store'])->name('sites.goals.store');
        Route::get('/sites/{website}/goals/preview', [GoalController::class, 'preview'])->name('sites.goals.preview');
        Route::get('/sites/{website}/goals/{goal}', [GoalController::class, 'show'])->name('sites.goals.show');
        Route::put('/sites/{website}/goals/{goal}', [GoalController::class, 'update'])->name('sites.goals.update');
        Route::put('/sites/{website}/goals/{goal}/target', [GoalController::class, 'target'])->name('sites.goals.target');
        Route::delete('/sites/{website}/goals/{goal}', [GoalController::class, 'archive'])->name('sites.goals.archive');
        Route::get('/sites/{website}/goals/{goal}/export', [GoalController::class, 'export'])->name('sites.goals.export');
        Route::get('/api/sites/{website}/goals/{goal}', [GoalController::class, 'api'])->name('sites.goals.api');
        Route::get('/sites/{website}/broken-links', [BrokenLinkController::class, 'index'])->name('sites.broken-links');
        Route::get('/sites/{website}/broken-links/export', [BrokenLinkController::class, 'export'])->name('sites.broken-links.export');
        Route::get('/sites/{website}/errors', [JsErrorController::class, 'index'])->name('sites.errors');
        Route::get('/sites/{website}/errors/export', [JsErrorController::class, 'export'])->name('sites.errors.export');
        Route::get('/sites/{website}/performance', [PerformanceController::class, 'index'])->name('sites.performance');
        Route::get('/sites/{website}/performance/export', [PerformanceController::class, 'export'])->name('sites.performance.export');
        Route::get('/sites/{website}/reading', [ReadingController::class, 'index'])->name('sites.reading');
        Route::get('/sites/{website}/crawlers', [CrawlerController::class, 'index'])->name('sites.crawlers');
        Route::get('/sites/{website}/crawlers/export', [CrawlerController::class, 'export'])->name('sites.crawlers.export');
        Route::get('/sites/{website}/reading/export', [ReadingController::class, 'export'])->name('sites.reading.export');
        Route::post('/sites/{website}/errors/resolve', [JsErrorController::class, 'resolve'])->name('sites.errors.resolve');
        // Event values: the event > property report.
        Route::get('/sites/{website}/events/properties', [EventPropertyController::class, 'index'])->name('sites.events.properties.index');
        Route::get('/sites/{website}/events/properties/export', [EventPropertyController::class, 'export'])->name('sites.events.properties.export');
        Route::get('/api/sites/{website}/events/properties', [EventPropertyController::class, 'api'])->name('sites.events.properties.api');
        Route::get('/sites/{website}/export', [AnalyticsController::class, 'export'])->name('sites.export');
        Route::get('/settings', [WorkspaceController::class, 'settings'])->name('settings');
        Route::get('/settings/data', [InstanceHealthController::class, 'data'])->name('settings.data');
        Route::get('/settings/updates', [InstanceHealthController::class, 'updates'])->name('settings.updates');
        Route::get('/settings/mail', [MailSettingsController::class, 'show'])->name('settings.mail');
        Route::put('/settings/mail', [MailSettingsController::class, 'update'])->name('settings.mail.update');
        Route::delete('/settings/mail', [MailSettingsController::class, 'reset'])->name('settings.mail.reset');
        Route::post('/settings/mail/test', [MailSettingsController::class, 'test'])->middleware('throttle:mail-test')->name('settings.mail.test');
        Route::get('/settings/license', [LicenseController::class, 'show'])->name('settings.license');
        Route::post('/settings/license', [LicenseController::class, 'activate'])->middleware('throttle:license')->name('settings.license.activate');
        Route::post('/settings/license/refresh', [LicenseController::class, 'refresh'])->middleware('throttle:license')->name('settings.license.refresh');
        Route::delete('/settings/license', [LicenseController::class, 'deactivate'])->name('settings.license.deactivate');
        Route::get('/settings/modules', [ModuleController::class, 'index'])->name('modules.index');
        Route::post('/settings/modules/install', [ModuleController::class, 'install'])->name('modules.install');
        Route::post('/settings/modules/catalog/refresh', [ModuleController::class, 'refreshCatalog'])->name('modules.catalog.refresh');
        Route::post('/settings/modules/catalog/{module}/install', [ModuleController::class, 'installFromCatalog'])->name('modules.catalog.install');
        Route::post('/settings/modules/{module}/update', [ModuleController::class, 'update'])->name('modules.update');
        Route::get('/settings/modules/{module}', [ModuleController::class, 'settings'])->name('modules.settings');
        Route::post('/settings/modules/{module}/scope', [ModuleController::class, 'updateScope'])->name('modules.scope');
        Route::post('/settings/modules/{module}/enable', [ModuleController::class, 'enable'])->name('modules.enable');
        Route::post('/settings/modules/{module}/disable', [ModuleController::class, 'disable'])->name('modules.disable');
        Route::get('/sites/{website}/favicon', SiteFaviconController::class)->middleware('throttle:site-favicon')->name('sites.favicon');
        Route::get('/sites/{website}/sharing', [ShareLinkController::class, 'index'])->name('sites.sharing');
        Route::post('/sites/{website}/sharing', [ShareLinkController::class, 'store'])->name('sites.sharing.store');
        Route::put('/sites/{website}/sharing/{link}', [ShareLinkController::class, 'update'])->name('sites.sharing.update');
        Route::delete('/sites/{website}/sharing/{link}', [ShareLinkController::class, 'destroy'])->name('sites.sharing.destroy');
        // Tracking pixels (COL-13): read by those who see the setup, created and revoked by those who manage measurement.
        // The e-mail section: the report of the e-mail pixels and campaigns, and the builder of campaign links.
        Route::get('/sites/{website}/emails', [EmailController::class, 'index'])->name('sites.emails');
        Route::get('/sites/{website}/email-links', [EmailController::class, 'links'])->name('sites.email-links');
        Route::get('/sites/{website}/pixels', [PixelController::class, 'index'])->name('sites.pixels');
        Route::post('/sites/{website}/pixels', [PixelController::class, 'store'])->name('sites.pixels.store');
        Route::delete('/sites/{website}/pixels/{pixel}', [PixelController::class, 'revoke'])->whereNumber('pixel')->name('sites.pixels.revoke');
        Route::put('/sites/{website}/pixels/{pixel}/consent', [PixelController::class, 'consent'])->whereNumber('pixel')->name('sites.pixels.consent');
        // read-api: management of the tokens of the read API (owners only)
        Route::get('/sites/{website}/api-tokens', [ApiTokenController::class, 'index'])->name('sites.api-tokens');
        Route::post('/sites/{website}/api-tokens', [ApiTokenController::class, 'store'])->name('sites.api-tokens.store');
        Route::delete('/sites/{website}/api-tokens/{token}', [ApiTokenController::class, 'destroy'])->whereNumber('token')->name('sites.api-tokens.destroy');
        Route::get('/sites/{website}/tracking', [WebsiteController::class, 'tracking'])->name('sites.tracking');
        // Installation check
        Route::get('/sites/{website}/tracking/verify', [TrackingCheckController::class, 'show'])->name('sites.verify');
        Route::get('/sites/{website}/onboarding', [SiteOnboardingController::class, 'show'])->name('sites.onboarding');
        Route::get('/api/sites/{website}/onboarding/status', [SiteOnboardingController::class, 'status'])->middleware('throttle:onboarding-status')->name('sites.onboarding.status');
        Route::post('/sites/{website}/tracking/probe', [TrackingCheckController::class, 'probeToken'])->middleware('throttle:tracker-probe')->name('sites.verify.probe');
        Route::get('/sites/{website}/team', [SiteMemberController::class, 'index'])->name('sites.team');
        Route::delete('/sites/{website}/team/me', [SiteMemberController::class, 'leave'])->name('sites.team.leave');
        Route::put('/sites/{website}/team/{member}', [SiteMemberController::class, 'update'])->whereNumber('member')->name('sites.team.update');
        Route::delete('/sites/{website}/team/{member}', [SiteMemberController::class, 'destroy'])->whereNumber('member')->name('sites.team.destroy');
        Route::post('/sites/{website}/invitations', [SiteInvitationController::class, 'store'])->name('sites.invitations.store');
        Route::post('/sites/{website}/invitations/{invitation}/resend', [SiteInvitationController::class, 'resend'])->whereNumber('invitation')->name('sites.invitations.resend');
        Route::delete('/sites/{website}/invitations/{invitation}', [SiteInvitationController::class, 'revoke'])->whereNumber('invitation')->name('sites.invitations.revoke');
        Route::get('/sites/{website}/{section}', [WorkspaceController::class, 'sitePage'])->whereIn('section', ['countries', 'pages', 'events', 'sessions', 'realtime', 'sources', 'campaigns', 'devices'])->name('sites.section');
        Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
        Route::get('/account/password', [AuthController::class, 'editPassword'])->name('password.edit');
        Route::put('/account/password', [AuthController::class, 'updatePassword'])->name('password.update');
        // two-factor: account security (2FA, open sessions, access log) and the instance switch
        Route::get('/account/security', [AccountSecurityController::class, 'show'])->name('account.security');
        Route::post('/account/security/two-factor', [AccountSecurityController::class, 'start'])->middleware('throttle:account-security')->name('account.security.two-factor.start');
        Route::post('/account/security/two-factor/confirm', [AccountSecurityController::class, 'confirm'])->middleware('throttle:account-security')->name('account.security.two-factor.confirm');
        Route::delete('/account/security/two-factor', [AccountSecurityController::class, 'disable'])->middleware('throttle:account-security')->name('account.security.two-factor.disable');
        Route::post('/account/security/recovery-codes', [AccountSecurityController::class, 'regenerateCodes'])->middleware('throttle:account-security')->name('account.security.recovery-codes');
        Route::delete('/account/security/sessions', [AccountSecurityController::class, 'revokeOthers'])->name('account.security.sessions.others');
        Route::delete('/account/security/sessions/{session}', [AccountSecurityController::class, 'revokeSession'])->whereNumber('session')->name('account.security.sessions.destroy');
        Route::get('/settings/security', [InstanceSecurityController::class, 'show'])->name('settings.security');
        Route::put('/settings/security', [InstanceSecurityController::class, 'update'])->name('settings.security.update');
        Route::get('/guides/{guide}', [GuideController::class, 'show'])->name('guides.show');
        Route::get('/demo/{website}', [DemoController::class, 'show'])->name('demo.show');
        Route::resource('sites', WebsiteController::class)->parameters(['sites' => 'website'])->except(['show']);
        // The address of a site opens its home; the overview report, with its filters, has an address of its own.
        Route::get('/sites/{website}', [SiteHomeController::class, 'show'])->name('sites.show');
        Route::get('/sites/{website}/overview', [WebsiteController::class, 'show'])->name('sites.overview');
    });
});
