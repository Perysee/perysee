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

use App\Analytics\Ingestion\BotFilter;
use App\Analytics\Ingestion\ReadingStats;
use App\Analytics\Ingestion\RejectionCause;
use App\Analytics\Ingestion\RejectionLog;
use App\Analytics\Ingestion\VitalStats;
use App\Analytics\Privacy\NormalizePath;
use App\Installation\InstallationState;
use App\Models\Website;
use App\Support\Coordination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/vitals: what is measured until a page is left: its Web Vitals grades (tracker 1.5.0) and its reading
 * (tracker 1.6.0), each counted only when its option is on. The same site, domain, consent, excluded path and quota rules as the collector; never retried by the tracker.
 */
class VitalCollectController extends Controller
{
    public function __invoke(Request $request, NormalizePath $normalize, VitalStats $stats, ReadingStats $reading): Response
    {
        abort_unless(app(InstallationState::class)->isLocked(), 503);
        abort_if(strlen($request->getContent()) > 2048, 413);
        $data = json_decode($request->getContent(), true);
        abort_unless(is_array($data), 422);
        $data = Validator::make($data, [
            'site' => ['required', 'uuid'], 'host' => ['required', 'string', 'max:253'],
            'path' => ['required', 'string', 'max:512', 'regex:/^\/(?!\/)/'], 'consent' => ['required', 'boolean'],
            'lcp' => ['sometimes', 'required', 'in:g,m,p'], 'inp' => ['sometimes', 'required', 'in:g,m,p'], 'cls' => ['sometimes', 'required', 'in:g,m,p'],
            'time' => ['sometimes', 'required', 'integer', 'between:0,1800'], 'depth' => ['required_with:time', 'integer', 'between:0,100'],
            'from' => ['required_with:time', 'integer', 'between:0,100'], 'first' => ['required_with:time', 'boolean'],
        ])->validate();
        $grades = array_intersect_key($data, array_flip(VitalStats::METRICS));
        abort_if($grades === [] && ! isset($data['time']), 422);
        $site = Website::where('public_id', $data['site'])->first();
        abort_unless($site && ! $site->deleting_at, 404);
        if (BotFilter::isBot((string) $request->userAgent())) {
            app(RejectionLog::class)->write(RejectionCause::Bot, $site->id);
            abort(403);
        }
        $host = strtolower(parse_url($request->header('Origin', ''), PHP_URL_HOST) ?? '');
        $grades = $site?->track_vitals ? $grades : [];
        $read = isset($data['time']) && $site->track_reading;
        abort_unless(($grades !== [] || $read) && $host === strtolower($data['host']) && in_array($host, $site->allowed_domains, true), 403);
        abort_if($site->consent_required && ! $data['consent'], 403);
        $path = $normalize($data['path']);
        foreach ($site->excluded_paths ?? [] as $rule) {
            abort_if(str_ends_with($rule, '*') ? str_starts_with($path, substr($rule, 0, -1)) : $path === $rule, 403);
        }
        $key = 'vitals:'.$site->id.':'.hash_hmac('sha256', $request->ip() ?? '', config('app.key'));
        abort_unless(app(Coordination::class)->throttle($key, (int) config('perysee.collect.rate_limit.max_attempts'), (int) config('perysee.collect.rate_limit.decay_seconds')), 429);
        if ($grades !== []) {
            $stats->record($site, $path, $grades);
        }
        if ($read) {
            $reading->record($site, $path, (int) $data['time'], (int) $data['depth'], (int) $data['from'], (bool) $data['first']);
        }

        return response('', 204, ['Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'no-store']);
    }
}
