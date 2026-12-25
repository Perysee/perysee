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

use App\Analytics\Ingestion\CrawlerStats;
use App\Analytics\Privacy\NormalizePath;
use App\Installation\InstallationState;
use App\Models\Website;
use App\Support\Coordination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/crawls: the visits of AI robots, counted and sent by the server of the site with its write key.
 */
class CrawlCollectController extends Controller
{
    public function __invoke(Request $request, NormalizePath $normalize, CrawlerStats $stats): Response
    {
        abort_unless(app(InstallationState::class)->isLocked(), 503);
        abort_if(strlen($request->getContent()) > 65536, 413);
        abort_unless(app(Coordination::class)->throttle('crawls:'.hash_hmac('sha256', $request->ip() ?? '', config('app.key')), 60, 60), 429);
        $data = json_decode($request->getContent(), true);
        abort_unless(is_array($data), 422);
        $site = is_string($data['site'] ?? null) ? Website::where('public_id', $data['site'])->first() : null;
        abort_unless($site && ! $site->deleting_at && $site->crawl_key_hash && hash_equals($site->crawl_key_hash, hash('sha256', (string) $request->bearerToken())), 403);
        $hits = Validator::make($data, [
            'hits' => ['required', 'array', 'max:100'], 'hits.*.bot' => ['required', Rule::in(CrawlerStats::BOTS)],
            'hits.*.path' => ['required', 'string', 'max:512', 'regex:/^\/(?!\/)/'], 'hits.*.count' => ['required', 'integer', 'between:1,100000'],
        ])->validate()['hits'];
        foreach ($hits as $hit) {
            $path = $normalize($hit['path']);
            if (! collect($site->excluded_paths ?? [])->contains(fn (string $rule): bool => str_ends_with($rule, '*') ? str_starts_with($path, substr($rule, 0, -1)) : $path === $rule)) {
                $stats->record($site, $hit['bot'], $path, (int) $hit['count']);
            }
        }

        return response('', 204, ['Cache-Control' => 'no-store']);
    }
}
