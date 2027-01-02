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
use App\Analytics\Ingestion\CollectionRejected;
use App\Analytics\Ingestion\Dimensions;
use App\Analytics\Ingestion\Geolocation;
use App\Analytics\Ingestion\RejectionCause;
use App\Analytics\Ingestion\RejectionLog;
use App\Analytics\Ingestion\SiteCache;
use App\Analytics\InstanceHealth;
use App\Analytics\Privacy\NormalizePath;
use App\Installation\InstallationState;
use App\Models\Pixel;
use App\Models\Website;
use App\Support\Coordination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * GET /p/{token}.gif (COL-13): records one load of a tracking pixel and answers a transparent GIF. The answer is the
 * same whatever happens (unknown or revoked token, refusal, failure), so that it tells nothing about the tokens, and
 * it is never cached, so that every load reaches the server. Outside the web group: no session, no cookie.
 *
 * The load is written like a collected event (same dimensions, country, quota, refusal log), always without a
 * session. A site that requires consent refuses its pixels, except an e-mail pixel whose sender attested that the
 * recipients agreed when they subscribed: its loads are recorded with that consent. Do Not Track and Global Privacy
 * Control are honoured, as by the tracker.
 */
final class PixelImageController extends Controller
{
    /** A transparent GIF of one pixel, 43 bytes. */
    public const GIF = 'R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==';

    /** The campaign a pixel address may carry (?c=), as people write it in a template. */
    public const CAMPAIGN_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9 _.:-]{0,63}$/D';

    /**
     * Mail image proxies that load the pictures of a message for its reader, or before it is read (Gmail, Yahoo):
     * their loads are counted apart. Apple Mail Privacy Protection has no such mark and cannot be told apart.
     */
    public const PROXIES = ['googleimageproxy', 'yahoomailproxy'];

    public function __invoke(Request $request, string $token, NormalizePath $normalize): Response
    {
        try {
            $this->record($request, $token, $normalize);
        } catch (CollectionRejected $rejection) {
            app(InstanceHealth::class)->failure('collection_rejections');
            app(RejectionLog::class)->record($rejection);
        } catch (Throwable $exception) {
            app(InstanceHealth::class)->failure('collection_failures');
            Log::warning('Pixel insert failed.', ['exception_type' => get_class($exception)]);
        }

        return self::image();
    }

    public static function image(): Response
    {
        return response(base64_decode(self::GIF), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function record(Request $request, string $token, NormalizePath $normalize): void
    {
        if (! app(InstallationState::class)->isLocked() || ! preg_match(Pixel::TOKEN_PATTERN, $token)) {
            return;
        }
        // The visitor asked not to be measured: nothing is written, as the tracker does.
        if ($request->header('DNT') === '1' || $request->header('Sec-GPC') === '1') {
            return;
        }
        $agent = strtolower($request->userAgent() ?? '');
        $proxied = $agent !== '' && array_filter(self::PROXIES, fn (string $proxy): bool => str_contains($agent, $proxy)) !== [];
        $robot = ! $proxied && BotFilter::isBot($agent);
        $campaign = $request->query('c');
        $campaign = is_string($campaign) && preg_match(self::CAMPAIGN_PATTERN, trim($campaign)) ? trim($campaign) : '';

        DB::transaction(function () use ($request, $token, $normalize, $campaign, $proxied, $robot): void {
            // One read for the pixel and its site.
            $site = Website::query()->select('websites.*', 'pixels.id as pixel_id', 'pixels.records as pixel_records', 'pixels.event_name as pixel_event', 'pixels.path as pixel_path', 'pixels.purpose as pixel_purpose', 'pixels.consent_basis as pixel_consent')
                ->join('pixels', 'pixels.website_id', '=', 'websites.id')
                ->where('pixels.token', $token)->whereNull('pixels.revoked_at')->sharedLock()->first();
            if (! $site || $site->deleting_at) {
                return;
            }
            CollectionRejected::if($robot, RejectionCause::Bot, 403, $site);
            // The sender attested that the recipients of this e-mail pixel agreed: their loads carry that consent.
            $agreed = $site->pixel_purpose === 'email' && $site->pixel_consent === 'recipient';
            CollectionRejected::if($site->consent_required && ! $agreed, RejectionCause::ConsentMissing, 403, $site);
            $pageview = $site->pixel_records === 'pageview';
            $path = $normalize($site->pixel_path ?: '/');
            if ($pageview) {
                foreach ($site->excluded_paths ?? [] as $rule) {
                    CollectionRejected::if(str_ends_with($rule, '*') ? str_starts_with($path, substr($rule, 0, -1)) : $path === $rule, RejectionCause::PathExcluded, 403, $site);
                }
            }
            $key = 'pixel:'.$site->pixel_id.':'.hash_hmac('sha256', $request->ip() ?? '', config('app.key'));
            CollectionRejected::unless(app(Coordination::class)->throttle($key, (int) config('perysee.collect.rate_limit.max_attempts'), (int) config('perysee.collect.rate_limit.decay_seconds')), RejectionCause::Quota, 429, $site);
            $now = now('UTC');
            if (! $site->first_collected_at) {
                DB::table('websites')->where('id', $site->id)->whereNull('first_collected_at')->update(['first_collected_at' => $now->format('Y-m-d H:i:s.v')]);
                SiteCache::flush();
            }
            $data = ['mode' => 'pageviews', 'event_name' => $pageview ? null : $site->pixel_event] + ($campaign === '' ? [] : ['utm_campaign' => $campaign]);
            DB::table('events')->insert(array_merge([
                'website_id' => $site->id, 'received_at' => $now->format('Y-m-d H:i:s.v'), 'event_type' => $pageview ? 1 : 2,
                'path' => $path, 'consent_given' => $agreed, 'session_key' => null, 'event_value' => null, 'event_props' => null,
            ], app(Dimensions::class)->values($data, $request, $site), app(Geolocation::class)->lookup($request->ip() ?? '')));
            DB::table('pixel_daily')->upsert(
                ['website_id' => $site->id, 'pixel_id' => $site->pixel_id, 'stat_date' => $now->copy()->setTimezone($site->timezone)->toDateString(), 'campaign' => $campaign, 'loads' => 1, 'proxied' => $proxied ? 1 : 0],
                ['website_id', 'pixel_id', 'stat_date', 'campaign'],
                ['loads' => DB::raw('loads + 1'), 'proxied' => DB::raw('proxied + '.($proxied ? 1 : 0))],
            );
        }, 3);
    }
}
