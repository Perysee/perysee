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

declare(strict_types=1);

namespace App\Modules;

/**
 * The version of the contract between the Core and its modules: the classes a module may extend or call
 * (ModuleProvider, ModuleSettings, ModuleScope::isActiveFor) and the browser object `Perysee`. It changes only when
 * one of them changes in a way that can break an existing module, so a module states the version it was written
 * for in `module.json` ("api") and the Core refuses a module written for another one instead of failing later.
 */
final class ModuleApi
{
    public const VERSION = 1;

    /**
     * The first Perysee release with domain events and the notification and report registries. These are additions
     * inside API 1, so the version does not change: a module that uses them states this release (or a later one) in
     * the "core" field of `module.json`, and an older Core refuses to enable it instead of failing while it runs.
     */
    public const DOMAIN_EVENTS_SINCE = '0.4.0';

    /**
     * The first Perysee release with chart markers from modules (ModuleProvider::chartMarkers) and with the site given
     * to a branding resolver (ModuleProvider::brand), with its optional favicon and dark logo. Additions inside API 1.
     */
    public const CHART_MARKERS_SINCE = '0.11.0';

    /**
     * The first Perysee release with the goal and funnel actions (App\Goals, App\Funnels): create, update and archive
     * from a checked definition, with the rules and limits of the interface. Additions inside API 1.
     */
    public const ACTIONS_SINCE = '0.13.0';

    /**
     * The first Perysee release with the read facade for modules (App\Modules\Reports\ModuleReports): totals, series,
     * breakdowns, goals and comparisons of a site, from the consolidated statistics. Additions inside API 1.
     */
    public const READ_API_SINCE = '0.13.0';

    /**
     * The first Perysee release with API routes for modules (ModuleProvider::loadApiRoutes): read-only routes under
     * /api/v1/modules/{id}, behind a site token that carries the scope "module:{id}". Additions inside API 1.
     */
    public const MODULE_API_SINCE = '0.14.0';

    /**
     * The first Perysee release with the outgoing e-mail queue (App\Mail\Outbox\Outbox, QueuedMail and
     * ModuleProvider::mailType): messages sent by the tick under an hourly cap, with retries. Additions inside API 1.
     */
    public const MAIL_QUEUE_SINCE = '0.15.0';

    /**
     * The first Perysee release with safe outgoing HTTP for modules (App\Support\Outbound): https only, public
     * addresses only, the checked IP address pinned, no redirection, five seconds. Additions inside API 1.
     */
    public const OUTBOUND_SINCE = '0.15.0';

    /**
     * The first Perysee release with four site roles (owner, analyst, viewer, client) and the site abilities seeSetup,
     * manageMeasurement and delete (App\Support\SiteRole, ADR 017). A module writes goals-like data with
     * manageMeasurement and shows its configuration pages with seeSetup; on an older release it can fall back to
     * update and view, which meant the same thing with two roles. Additions inside API 1.
     */
    public const SITE_ROLES_SINCE = '0.16.0';

    /**
     * The first Perysee release where a module can read the audit of one site and its measurement settings
     * (App\Analytics\Audit\ConfigurationAudit::forSite and measurementOf), read-only. Additions inside API 1.
     */
    public const SITE_AUDIT_SINCE = '0.16.0';

    /**
     * The first Perysee release with printable A4 documents built from plain data (App\Modules\Reports\PrintDocument)
     * and the activity and brand of a site in the read facade (ModuleReports::activity and ::brand). Additions inside API 1.
     */
    public const PRINT_DOCUMENT_SINCE = '0.16.0';

    /**
     * The first Perysee release with what an assistant needs (Additions inside API 1):
     *  - in the read facade, the event names, the paths seen, the counts of named events, the values of an event
     *    property, the report of one goal with its amounts, and the tracking setup of a site (ModuleReports);
     *  - the platform a plugin reported (App\Support\Integration\PlatformReport);
     *  - the automatic tracking options written with the continuity log (App\Analytics\UpdateTrackingOptions);
     *  - outbound calls with a longer timeout, GET, and a local service on a VPS (OutboundHttp, OutboundUrl,
     *    App\Support\Outbound\LocalNetwork);
     *  - the slot `app.topbar.actions` and the chat components of Nuxt UI in the browser.
     */
    public const ASSISTANT_API_SINCE = '0.17.0';

    /**
     * The first Perysee release with, in the read facade (ModuleReports): the funnels of a site and the last report
     * calculated for one, what arrived in the last minutes, and the filter of a breakdown.
     */
    public const FUNNELS_LIVE_SINCE = '0.21.0';

    /**
     * The first Perysee release where a printable document is also a PDF (PrintDocument::pdf, ::pdfResponse and
     * ::pdfAttachment, drawn when a queued e-mail leaves), where a brand may give its logo as a file for it
     * ("logo_file"), and where a menu entry of a module takes keywords for the command palette.
     */
    public const PDF_SINCE = '0.23.0';

    /**
     * The first Perysee release where a module may answer on /l/{code} (ModuleProvider::loadShortRoutes), the short
     * address of a link, and where a menu entry may be placed in the Email group of a site.
     */
    public const SHORT_ROUTES_SINCE = '0.25.0';

    /** The first Perysee release where a menu entry may be placed in the Traffic, Audience or Behavior group of a site. */
    public const MENU_PLACES_SINCE = '0.26.0';
}
