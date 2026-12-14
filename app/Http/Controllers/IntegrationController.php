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

namespace App\Http\Controllers;

use App\Models\Website;
use App\Support\Coordination;
use App\Support\Integration\PlatformReport;
use App\Support\Ui;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What a WordPress or PrestaShop plugin needs to install the tracker on a site, read by the plugin's server with the
 * public site key: the script address, its data attributes and the site currency, all already public in the pages of
 * the site. The plugin reports its platform and version at the same time (PlatformReport). It is not on the
 * collection path, writes at most one row, and is limited per site and per address.
 */
final class IntegrationController
{
    public function __construct(private readonly Coordination $coordination, private readonly PlatformReport $platforms) {}

    public function show(Request $request, string $publicId): JsonResponse
    {
        $headers = ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'];
        if (! $this->coordination->throttle('integration:ip:'.sha1((string) $request->ip()), 30, 60)) {
            return response()->json(['error' => 'Too many requests.'], 429, $headers + ['Retry-After' => '60']);
        }
        $site = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $publicId) === 1
            ? Website::query()->where('public_id', $publicId)->whereNull('deleting_at')->first()
            : null;
        if ($site === null) {
            return response()->json(['error' => 'Unknown site.'], 404, $headers);
        }
        $platform = $request->query('platform');
        $version = $request->query('version');
        if (is_string($platform) && is_string($version) && $this->coordination->throttle('integration:site:'.$site->id, 10, 3600)) {
            $flags = array_intersect_key($request->query(), array_flip(PlatformReport::FLAGS));
            $this->platforms->record($site, $platform, $version, $flags);
        }

        return response()->json([
            'site' => $site->public_id,
            'script' => route('tracker.script'),
            'attributes' => Ui::snippetAttributes($site),
            'currency' => $site->currency,
            'mode' => $site->tracking_mode,
        ], 200, $headers);
    }
}
