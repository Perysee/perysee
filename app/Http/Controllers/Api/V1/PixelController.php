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

namespace App\Http\Controllers\Api\V1;

use App\Analytics\Pixels\PixelStats;
use App\Analytics\Reporting\Reports;
use App\Http\Api\ApiError;
use App\Http\Api\ApiScopes;
use App\Http\Controllers\Controller;
use App\Models\Pixel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tracking pixels and their loads, the figures of the pixels screen. Never the token of a pixel: it records loads,
 * and reading the API must not hand out a way to write.
 */
class PixelController extends Controller
{
    public function __construct(private PixelStats $stats, private Reports $reports) {}

    private function describe(Pixel $pixel): array
    {
        return [
            'id' => $pixel->id,
            'name' => $pixel->name,
            'purpose' => $pixel->purpose,
            'records' => $pixel->records,
            'event_name' => $pixel->event_name,
            'path' => $pixel->path,
            'revoked' => $pixel->revoked_at !== null,
            'created_at' => $pixel->created_at?->toIso8601String(),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        ApiScopes::require($request, 'pixels');
        $site = $request->attributes->get('api_site');
        $data = Pixel::where('website_id', $site->id)->orderBy('name')->orderBy('id')->get()
            ->map(fn (Pixel $pixel): array => $this->describe($pixel))->all();

        return response()->json(['data' => $data, 'meta' => ['api_version' => 1]]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        ApiScopes::require($request, 'pixels');
        $site = $request->attributes->get('api_site');
        $pixel = ctype_digit($id) ? Pixel::where('website_id', $site->id)->find((int) $id) : null;
        if ($pixel === null) {
            throw ApiError::notFound();
        }
        // Loads are counted per day and campaign only: no filter, comparison or hourly series applies to them.
        $request->validate([
            'filters' => ['prohibited'], 'compare' => ['prohibited'], 'source_group' => ['prohibited'],
            'provider' => ['prohibited'], 'granularity' => ['prohibited'], 'value' => ['prohibited'],
        ]);
        // The last 30 days by default, as on the pixels screen.
        if (! $request->has('period') && ! $request->has('from')) {
            $request->merge(['period' => '30d']);
        }
        $period = $this->reports->period($request, $site);

        return response()->json(['data' => [
            'pixel' => $this->describe($pixel),
            'period' => ['from' => $period['from'], 'to' => $period['to'], 'timezone' => $site->timezone],
        ] + $this->stats->between($pixel->id, $period['from'], $period['to']), 'meta' => ['api_version' => 1]]);
    }
}
