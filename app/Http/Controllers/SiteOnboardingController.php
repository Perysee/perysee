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

namespace App\Http\Controllers;

use App\Analytics\Diagnostics\TrackerCheck;
use App\Models\Website;
use App\Support\Integration\PlatformReport;
use App\Support\Ui;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Response;

/**
 * The guide that follows the creation of a site: how to install the tracker on its platform, then a live wait for
 * the first event. It can be opened again from the site settings. Nothing is stored about it: the site is set up
 * once its first event arrived (`first_collected_at`). Owners and editors only, like the settings of the site.
 */
class SiteOnboardingController extends Controller
{
    /** The documentation pages of the plugins, under the docs address of the instance. */
    public const GUIDES = ['wordpress' => '/integrations/wordpress', 'prestashop' => '/integrations/prestashop'];

    public function show(Website $website, PlatformReport $platforms): Response
    {
        Gate::authorize('update', $website);
        abort_if($website->deleting_at, 404);

        return Ui::render('sites.onboarding', [
            'website' => $website,
            'collectorRoot' => rtrim(url('/'), '/'),
            'guides' => self::GUIDES,
            'platform' => $platforms->of($website),
            'received' => $website->first_collected_at !== null,
            'statusUrl' => route('sites.onboarding.status', $website),
        ]);
    }

    /**
     * Whether the first event arrived, its page and type, the platform a plugin reported, and the reasons events were
     * refused. Polled every 5 seconds by the guide, for 2 minutes at most; the route limits it per person.
     */
    public function status(Website $website, TrackerCheck $check, PlatformReport $platforms): JsonResponse
    {
        Gate::authorize('update', $website);
        abort_if($website->deleting_at, 404);
        $result = $check->for($website);

        return response()->json([
            'state' => $result['state'],
            'first_collected_at' => $result['first_collected_at'],
            'last_event' => $result['last_event'],
            'rejections' => $result['rejections'],
            'platform' => $platforms->of($website),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
