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

use App\Analytics\Ingestion\BlockedReferrers;
use App\Analytics\Ingestion\BotFilter;
use App\Analytics\Ingestion\CollectionRejected;
use App\Analytics\Ingestion\CollectorHeaders;
use App\Analytics\Ingestion\Dimensions;
use App\Analytics\Ingestion\EventValues;
use App\Analytics\Ingestion\Geolocation;
use App\Analytics\Ingestion\ProbeToken;
use App\Analytics\Ingestion\RejectionCause;
use App\Analytics\Ingestion\RejectionLog;
use App\Analytics\Ingestion\SiteCache;
use App\Analytics\Ingestion\TrackerAsset;
use App\Analytics\Ingestion\VisitorCounter;
use App\Analytics\InstanceHealth;
use App\Analytics\Privacy\NormalizePath;
use App\Installation\InstallationState;
use App\Models\Website;
use App\Support\BatchThrottle;
use App\Support\Coordination;
use App\Support\ReplayClaims;
use App\Support\ReplayMarks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class TrackingController extends Controller
{
    /** A grouped send (ADR 015): at most this many events, this many bytes in all and per event once re-encoded. */
    public const BATCH_ITEMS = 20;

    public const BATCH_BYTES = 32768;

    public const ITEM_BYTES = 4096;

    /** The longest a tracker may hold an event before sending it; older ones are dropped by the tracker. */
    public const MAX_AGE_SECONDS = 900;

    /**
     * How long a stored send is remembered by its identifier (`b`), so that its replay is not stored twice: the
     * tracker never replays an event older than MAX_AGE_SECONDS.
     */
    public const BATCH_MARK_SECONDS = 900;

    public function script(Request $request, TrackerAsset $asset): Response
    {
        $encoding = AcceptHeader::fromString($request->header('Accept-Encoding', ''));
        $gzip = ($encoding->get('gzip') ?? $encoding->get('*'))?->getQuality() > 0;
        $path = $asset->path($gzip);
        abort_unless(is_file($path), 503, 'Build the tracking script before deployment.');
        // Same rule as public/.htaccess, which serves this file without PHP when it can (ADR 015).
        $cache = $request->query->has('v') ? 'public, max-age=31536000, immutable' : 'public, max-age=3600';
        $headers = ['Content-Type' => 'application/javascript; charset=UTF-8', 'Cache-Control' => $cache, 'Vary' => 'Accept-Encoding', 'Access-Control-Allow-Origin' => '*', 'X-Content-Type-Options' => 'nosniff'];
        if ($gzip) {
            $headers['Content-Encoding'] = 'gzip';
        }

        return response(file_get_contents($path), 200, $headers);
    }

    public function collect(Request $request, NormalizePath $normalize): Response
    {
        abort_unless(app(InstallationState::class)->isLocked(), 503);
        // Delivery batching (ADR 015): a JSON list is a batch; an object keeps the path below.
        if (str_starts_with(ltrim($request->getContent()), '[')) {
            return $this->collectBatch($request, $normalize);
        }
        // Installation diagnostics: a refused request is filed by cause in the catch below, after the rollback.
        $values = app(EventValues::class);
        $prepared = null;
        $duplicate = false;
        $replayed = false;
        $siteId = null;
        $siteKey = null;
        /** @var array<int, list<string>> $held the marks taken, given back unless the events are committed */
        $held = [];
        try {
            CollectionRejected::if(strlen($request->getContent()) > 4096, RejectionCause::InvalidPayload, 413);
            $contentType = strtolower(explode(';', $request->header('Content-Type', ''))[0]);
            CollectionRejected::unless(in_array($contentType, ['application/json', 'text/plain'], true), RejectionCause::InvalidPayload, 415);
            $data = json_decode($request->getContent(), true);
            CollectionRejected::unless(is_array($data), RejectionCause::InvalidPayload, 422);
            [$data, $extra] = $this->validated($data, $values, $siteKey);
            // Installation check: a signed "Test now" request proves the collector and the database without storing an event.
            if ($request->headers->has(ProbeToken::HEADER) && app(ProbeToken::class)->valid($request->header(ProbeToken::HEADER), $data['site'])) {
                $probe = $this->probe($request, $data['site']);
                if ($probe) {
                    return $probe;
                }
            }
            $prepared = $values->prepare($extra, $data);
            DB::transaction(function () use ($data, $request, $normalize, $values, $prepared, &$duplicate, &$replayed, &$siteId, &$held): void {
                [$duplicate, $replayed, $siteId] = [false, false, null];
                $site = SiteCache::find($data['site']);
                CollectionRejected::unless($site && ! $site->deleting_at, RejectionCause::UnknownSite, 404, origin: $request->header('Origin'));
                CollectionRejected::if(BotFilter::isBot((string) $request->userAgent()), RejectionCause::Bot, 403, $site);
                $origin = $request->header('Origin', '');
                $host = strtolower(parse_url($origin, PHP_URL_HOST) ?? '');
                CollectionRejected::unless(in_array(parse_url($origin, PHP_URL_SCHEME), ['http', 'https'], true) && $host === strtolower($data['host']) && in_array($host, $site->allowed_domains, true), RejectionCause::DomainNotAllowed, 403, $site, origin: $origin);
                CollectionRejected::if($site->consent_required && ! $data['consent'], RejectionCause::ConsentMissing, 403, $site);
                CollectionRejected::unless($site->tracking_mode === $data['mode'], RejectionCause::ModeMismatch, 422, $site);
                CollectionRejected::if($site->tracking_mode === 'sessions' ? empty($data['session']) : ! empty($data['session']), RejectionCause::ModeMismatch, 422, $site);
                CollectionRejected::if(BlockedReferrers::matches($site, $data['ref'] ?? null), RejectionCause::ReferrerBlocked, 403, $site);
                $path = $normalize($data['path']);
                foreach ($site->excluded_paths ?? [] as $rule) {
                    CollectionRejected::if(str_ends_with($rule, '*') ? str_starts_with($path, substr($rule, 0, -1)) : $path === $rule, RejectionCause::PathExcluded, 403, $site);
                }
                if (isset($data['b']) && ! $this->claim($site->id, $data['b'], $held)) {
                    $replayed = true;

                    return;
                }
                $siteId = $site->id;
                $key = 'collect:'.$site->id.':'.hash_hmac('sha256', $request->ip() ?? '', config('app.key'));
                CollectionRejected::unless(app(Coordination::class)->throttle($key, (int) config('perysee.collect.rate_limit.max_attempts'), (int) config('perysee.collect.rate_limit.decay_seconds')), RejectionCause::Quota, 429, $site);
                $received = now('UTC')->subSeconds($data['age'] ?? 0)->format('Y-m-d H:i:s.v');
                if (! $site->first_collected_at) {
                    DB::table('websites')->where('id', $site->id)->whereNull('first_collected_at')->update(['first_collected_at' => $received]);
                    SiteCache::flush();
                }
                if (! $values->claim($prepared, $site, $data['event_name'] ?? '', substr($received, 0, 19))) {
                    $duplicate = true;

                    return;
                }
                $this->insertWhileCollecting([array_merge([
                    'website_id' => $site->id, 'received_at' => $received, 'event_type' => $data['type'] === 'event' ? 2 : 1,
                    'path' => $path, 'consent_given' => (bool) $data['consent'],
                    'session_key' => $site->tracking_mode === 'sessions' ? hash_hmac('sha256', $site->public_id.':'.$data['session'], config('app.key')) : null,
                ], app(Dimensions::class)->values($data, $request, $site), app(Geolocation::class)->lookup($request->ip() ?? ''), $prepared['columns'])], $request);
                if ($site->track_visitors && $data['type'] !== 'event') {
                    app(VisitorCounter::class)->record($site, $request->ip() ?? '', (string) $request->userAgent(), $received);
                }
            }, 3);
            $held = [];
            if ($siteId !== null && isset($data['b'])) {
                $this->markStored($siteId, [$data['b']]);
            }
        } catch (ValidationException $exception) {
            app(InstanceHealth::class)->failure('collection_rejections');
            app(RejectionLog::class)->write(RejectionCause::InvalidPayload, null, $siteKey ?? null);
            throw $exception;
        } catch (HttpExceptionInterface $exception) {
            app(InstanceHealth::class)->failure('collection_rejections');
            if ($exception instanceof CollectionRejected) {
                app(RejectionLog::class)->record($exception);
            }
            throw $exception;
        } catch (Throwable $exception) {
            app(InstanceHealth::class)->failure('collection_failures');
            Log::warning('Tracking insert failed.', ['exception_type' => get_class($exception)]);

            return CollectorHeaders::apply(response('', 503));
        } finally {
            $this->release($held);
        }

        $headers = ['Access-Control-Allow-Origin' => '*', 'Vary' => 'Origin', 'Cache-Control' => 'no-store'];
        // Event values: what was dropped or masked, and an order that was already counted. The event itself is kept.
        if (! $duplicate && ! $replayed && ($truncated = $values->header($prepared))) {
            app(InstanceHealth::class)->failure('property_truncations');
            $headers += ['X-Perysee-Truncated' => $truncated, 'Access-Control-Expose-Headers' => 'X-Perysee-Truncated'];
        }
        if ($duplicate || $replayed) {
            $headers += ['X-Perysee-Duplicate' => $replayed ? 'batch' : 'order', 'Access-Control-Expose-Headers' => 'X-Perysee-Duplicate'];
        }

        return CollectorHeaders::apply(response('', 204, $headers));
    }

    /**
     * Inserts the events of one site, only while that site stands: the statement reads its row with a shared lock,
     * held until the commit, so a deletion waits and one already committed keeps the events out. The site may come
     * from the cache, and an event without a site would stop the aggregation: this is what prevents it, in the insert
     * itself, without a query of its own.
     *
     * @param  non-empty-list<array<string, mixed>>  $rows  all with the same columns
     */
    private function insertWhileCollecting(array $rows, Request $request): void
    {
        $columns = array_keys($rows[0]);
        $source = null;
        foreach ($rows as $position => $row) {
            // The join does not keep the order of the send: the rank restores it, so that ids follow it.
            $select = DB::query()->selectRaw('? as hit_order', [$position]);
            foreach ($columns as $column) {
                $select->selectRaw('? as '.DB::getQueryGrammar()->wrap($column), [$row[$column]]);
            }
            $source = $source === null ? $select : $source->unionAll($select);
        }
        $stored = DB::table('events')->insertUsing($columns, DB::query()->fromSub($source, 'hit')
            ->join('websites', 'websites.id', '=', 'hit.website_id')->whereNull('websites.deleting_at')
            ->select(array_map(fn (string $column): string => 'hit.'.$column, $columns))->orderBy('hit.hit_order')->sharedLock());
        CollectionRejected::unless($stored === count($rows), RejectionCause::UnknownSite, 404, origin: $request->header('Origin'));
    }

    /**
     * Checks one v1 payload: the allowed keys, then the rules. The optional value, props and id are taken apart
     * for EventValues; `$siteKey` is set as soon as the payload names a site, so that a refusal can be filed under it.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function validated(array $data, EventValues $values, ?string &$siteKey): array
    {
        $extra = $values->take($data);
        $siteKey = is_string($data['site'] ?? null) ? $data['site'] : null;
        CollectionRejected::if(array_diff(array_keys($data), ['v', 'site', 'type', 'mode', 'host', 'path', 'session', 'consent', 'event_name', 'ref', 'utm_source', 'utm_medium', 'utm_campaign', 'device_hint', 'age', 'b']), RejectionCause::InvalidPayload, 422, siteKey: $siteKey);
        $data = Validator::make($data, [
            'v' => ['required', 'integer', 'in:1'], 'site' => ['required', 'uuid'], 'type' => ['required', 'in:pageview,event'],
            'mode' => ['required', 'in:pageviews,sessions'], 'host' => ['required', 'string', 'max:253'],
            'path' => ['required', 'string', 'max:512', 'regex:/^\/(?!\/)/'],
            'event_name' => ['required_if:type,event', 'prohibited_if:type,pageview', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9_.:-]*$/D'],
            'device_hint' => ['sometimes', 'nullable', 'in:tablet'],
            'ref' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'utm_source' => ['sometimes', 'nullable', 'string', 'max:100'], 'utm_medium' => ['sometimes', 'nullable', 'string', 'max:100'], 'utm_campaign' => ['sometimes', 'nullable', 'string', 'max:100'],
            'consent' => ['required', 'boolean'], 'session' => ['nullable', 'string', 'regex:/^[a-f0-9]{32}$/'],
            // Seconds the tracker held the event (a grouped or replayed send): received_at is moved back by as much.
            'age' => ['sometimes', 'integer', 'min:0', 'max:'.self::MAX_AGE_SECONDS],
            // The send the event left in, kept when it is replayed: a send already stored is not stored again.
            'b' => ['sometimes', 'required', 'string', 'regex:/^[0-9a-f]{16}$/D'],
        ])->validate();

        return [$data, $extra];
    }

    /**
     * A list of 1 to 20 v1 objects for one site (ADR 015). What concerns the request (size, site, origin, quota) refuses
     * the whole batch; what concerns one element (its shape, host, consent, mode, path) drops that element only, filed
     * and counted like a refused single event. The kept elements are stored in one transaction and one insert.
     */
    private function collectBatch(Request $request, NormalizePath $normalize): Response
    {
        $values = app(EventValues::class);
        $siteKey = null;
        /** @var list<CollectionRejected> $refused */
        $refused = [];
        $file = function () use (&$refused): void {
            foreach ($refused as $rejection) {
                app(InstanceHealth::class)->failure('collection_rejections');
            }
            // The site named by the refused elements is looked up once for the whole batch.
            app(RejectionLog::class)->recordAll($refused);
            $refused = [];
        };
        $stored = 0;
        $duplicate = false;
        $replayed = false;
        /** @var list<string> $sends the identifiers of the sends to remember once the transaction is committed */
        $sends = [];
        $siteId = null;
        $truncation = ['dropped' => 0, 'notes' => []];
        /** @var array<int, list<string>> $held */
        $held = [];
        try {
            $content = $request->getContent();
            CollectionRejected::if(strlen($content) > self::BATCH_BYTES, RejectionCause::InvalidPayload, 413);
            $contentType = strtolower(explode(';', $request->header('Content-Type', ''))[0]);
            CollectionRejected::unless(in_array($contentType, ['application/json', 'text/plain'], true), RejectionCause::InvalidPayload, 415);
            $items = json_decode($content, true);
            CollectionRejected::unless(is_array($items) && array_is_list($items) && $items !== [] && count($items) <= self::BATCH_ITEMS, RejectionCause::InvalidPayload, 422);
            $sites = array_values(array_unique(array_filter(array_map(fn (mixed $item): ?string => is_array($item) && is_string($item['site'] ?? null) ? $item['site'] : null, $items), 'is_string')));
            CollectionRejected::unless(count($sites) === 1, RejectionCause::InvalidPayload, 422);
            $siteKey = $sites[0];
            $accepted = [];
            foreach ($items as $item) {
                try {
                    CollectionRejected::unless(is_array($item) && $item !== [] && ! array_is_list($item) && strlen((string) json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) <= self::ITEM_BYTES, RejectionCause::InvalidPayload, 422, siteKey: $siteKey);
                    $key = null;
                    [$data, $extra] = $this->validated($item, $values, $key);
                    $accepted[] = [$data, $values->prepare($extra, $data)];
                } catch (ValidationException) {
                    $refused[] = new CollectionRejected(RejectionCause::InvalidPayload, 422, siteKey: $siteKey);
                } catch (CollectionRejected $rejection) {
                    $refused[] = $rejection;
                }
            }
            $before = $refused;
            if ($accepted !== []) {
                DB::transaction(function () use ($accepted, $siteKey, $request, $normalize, $values, $before, &$refused, &$stored, &$duplicate, &$replayed, &$sends, &$siteId, &$truncation, &$held): void {
                    // A retried transaction starts again from what was known before it.
                    [$refused, $stored, $duplicate, $replayed, $sends, $siteId, $truncation] = [$before, 0, false, false, [], null, ['dropped' => 0, 'notes' => []]];
                    $site = SiteCache::find($siteKey);
                    CollectionRejected::unless($site && ! $site->deleting_at, RejectionCause::UnknownSite, 404, origin: $request->header('Origin'));
                    CollectionRejected::if(BotFilter::isBot((string) $request->userAgent()), RejectionCause::Bot, 403, $site);
                    $origin = $request->header('Origin', '');
                    $host = strtolower(parse_url($origin, PHP_URL_HOST) ?? '');
                    CollectionRejected::unless(in_array(parse_url($origin, PHP_URL_SCHEME), ['http', 'https'], true) && in_array($host, $site->allowed_domains, true), RejectionCause::DomainNotAllowed, 403, $site, origin: $origin);
                    $kept = [];
                    foreach ($accepted as [$data, $prepared]) {
                        try {
                            CollectionRejected::unless($host === strtolower($data['host']), RejectionCause::DomainNotAllowed, 403, $site, origin: $origin);
                            CollectionRejected::if($site->consent_required && ! $data['consent'], RejectionCause::ConsentMissing, 403, $site);
                            CollectionRejected::unless($site->tracking_mode === $data['mode'], RejectionCause::ModeMismatch, 422, $site);
                            CollectionRejected::if($site->tracking_mode === 'sessions' ? empty($data['session']) : ! empty($data['session']), RejectionCause::ModeMismatch, 422, $site);
                            CollectionRejected::if(BlockedReferrers::matches($site, $data['ref'] ?? null), RejectionCause::ReferrerBlocked, 403, $site);
                            $path = $normalize($data['path']);
                            foreach ($site->excluded_paths ?? [] as $rule) {
                                CollectionRejected::if(str_ends_with($rule, '*') ? str_starts_with($path, substr($rule, 0, -1)) : $path === $rule, RejectionCause::PathExcluded, 403, $site);
                            }
                            $kept[] = [$data, $prepared, $path];
                        } catch (CollectionRejected $rejection) {
                            $refused[] = $rejection;
                        }
                    }
                    // A replayed send (a retry after a network error or a refusal) is dropped when it was already stored:
                    // one cache operation per distinct identifier, usually one for the whole batch.
                    $sends = array_values(array_unique(array_filter(array_map(fn (array $element): ?string => $element[0]['b'] ?? null, $kept), 'is_string')));
                    $known = array_values(array_filter($sends, function (string $send) use ($site, &$held): bool {
                        return ! $this->claim($site->id, $send, $held);
                    }));
                    if ($known !== []) {
                        $replayed = true;
                        $sends = array_values(array_diff($sends, $known));
                        $kept = array_values(array_filter($kept, fn (array $element): bool => ! in_array($element[0]['b'] ?? null, $known, true)));
                    }
                    if ($kept === []) {
                        return;
                    }
                    $siteId = $site->id;
                    $key = 'collect:'.$site->id.':'.hash_hmac('sha256', $request->ip() ?? '', config('app.key'));
                    CollectionRejected::unless($this->allows($key, count($kept)), RejectionCause::Quota, 429, $site);
                    $now = now('UTC');
                    if (! $site->first_collected_at) {
                        DB::table('websites')->where('id', $site->id)->whereNull('first_collected_at')->update(['first_collected_at' => $now->format('Y-m-d H:i:s.v')]);
                        SiteCache::flush();
                    }
                    $geo = app(Geolocation::class)->lookup($request->ip() ?? '');
                    $dimensions = app(Dimensions::class);
                    $rows = [];
                    foreach ($kept as [$data, $prepared, $path]) {
                        $received = $now->copy()->subSeconds($data['age'] ?? 0)->format('Y-m-d H:i:s.v');
                        if (! $values->claim($prepared, $site, $data['event_name'] ?? '', substr($received, 0, 19))) {
                            $duplicate = true;

                            continue;
                        }
                        $truncation['dropped'] += $prepared['dropped'];
                        $truncation['notes'] = array_values(array_unique([...$truncation['notes'], ...$prepared['notes']]));
                        // Every row has the same columns, so that one multi-row insert takes them all.
                        $rows[] = array_merge([
                            'website_id' => $site->id, 'received_at' => $received, 'event_type' => $data['type'] === 'event' ? 2 : 1,
                            'path' => $path, 'consent_given' => (bool) $data['consent'],
                            'session_key' => $site->tracking_mode === 'sessions' ? hash_hmac('sha256', $site->public_id.':'.$data['session'], config('app.key')) : null,
                            'event_value' => null, 'event_props' => null,
                        ], $dimensions->values($data, $request, $site), $geo, $prepared['columns']);
                    }
                    if ($rows !== []) {
                        $this->insertWhileCollecting($rows, $request);
                    }
                    $views = array_column(array_filter($rows, fn (array $row): bool => $row['event_type'] === 1), 'received_at');
                    if ($site->track_visitors && $views !== []) {
                        app(VisitorCounter::class)->record($site, $request->ip() ?? '', (string) $request->userAgent(), ...$views);
                    }
                    $stored = count($rows);
                }, 3);
                $held = [];
                if ($siteId !== null) {
                    $this->markStored($siteId, $sends);
                }
            }
        } catch (ValidationException|HttpExceptionInterface $exception) {
            $file();
            app(InstanceHealth::class)->failure('collection_rejections');
            if ($exception instanceof CollectionRejected) {
                app(RejectionLog::class)->record($exception);
            }
            throw $exception;
        } catch (Throwable $exception) {
            $file();
            app(InstanceHealth::class)->failure('collection_failures');
            Log::warning('Tracking insert failed.', ['exception_type' => get_class($exception)]);

            return CollectorHeaders::apply(response('', 503));
        } finally {
            $this->release($held);
        }
        $first = $refused[0] ?? null;
        $file();
        if ($stored === 0 && ! $duplicate && ! $replayed && $first) {
            // Nothing of the batch was kept: answer like the single refused event would have.
            return CollectorHeaders::apply(response('', $first->getStatusCode(), ['Cache-Control' => 'no-store']));
        }
        $headers = ['Access-Control-Allow-Origin' => '*', 'Vary' => 'Origin', 'Cache-Control' => 'no-store'];
        $exposed = [];
        if ($truncated = $values->header($truncation)) {
            app(InstanceHealth::class)->failure('property_truncations');
            $headers['X-Perysee-Truncated'] = $truncated;
            $exposed[] = 'X-Perysee-Truncated';
        }
        if ($duplicate || $replayed) {
            // What was not stored again: an order already counted, a send already stored, or both.
            $headers['X-Perysee-Duplicate'] = implode(', ', array_keys(array_filter(['order' => $duplicate, 'batch' => $replayed])));
            $exposed[] = 'X-Perysee-Duplicate';
        }
        if ($exposed !== []) {
            $headers['Access-Control-Expose-Headers'] = implode(', ', $exposed);
        }

        return CollectorHeaders::apply(response('', 204, $headers));
    }

    /**
     * Takes the mark of a send (its `b` identifier) before its events are stored, so that the same send arriving at
     * the same moment is not stored twice. False when it is already taken: a replay. `$held` lists what this request
     * holds, so that a retried transaction does not take its own marks for a replay. A Coordination that only knows
     * ReplayMarks keeps the older, non-atomic protection.
     *
     * @param  array<int, list<string>>  $held
     */
    private function claim(int $siteId, string $send, array &$held): bool
    {
        if (in_array($send, $held[$siteId] ?? [], true)) {
            return true;
        }
        $coordination = app(Coordination::class);
        if ($coordination instanceof ReplayClaims) {
            $claimed = $coordination->claim($siteId, $send, self::BATCH_MARK_SECONDS);
        } elseif ($coordination instanceof ReplayMarks) {
            return ! $coordination->stored($siteId, $send);
        } else {
            $claimed = Cache::add('collect:batch:'.$siteId.':'.$send, 1, self::BATCH_MARK_SECONDS);
        }
        if ($claimed) {
            $held[$siteId][] = $send;
        }

        return $claimed;
    }

    /**
     * Gives back the marks of a request whose events were not stored, so that its replay is stored.
     *
     * @param  array<int, list<string>>  $held
     */
    private function release(array $held): void
    {
        $coordination = app(Coordination::class);
        foreach ($held as $siteId => $sends) {
            try {
                if ($coordination instanceof ReplayClaims) {
                    $coordination->release($siteId, $sends);
                } else {
                    foreach ($sends as $send) {
                        Cache::forget('collect:batch:'.$siteId.':'.$send);
                    }
                }
            } catch (Throwable) {
                // The mark expires on its own.
            }
        }
    }

    /**
     * Remembers the sends of a Coordination that cannot take their mark beforehand, once their events are committed.
     * A failure of the cache here is swallowed: at worst a later replay is stored twice.
     *
     * @param  list<string>  $sends
     */
    private function markStored(int $siteId, array $sends): void
    {
        $coordination = app(Coordination::class);
        if ($coordination instanceof ReplayMarks && ! $coordination instanceof ReplayClaims) {
            $coordination->markStored($siteId, $sends, self::BATCH_MARK_SECONDS);
        }
    }

    /**
     * Asks the collection quota for `$hits` events at once. A Coordination bound by a module may implement only the
     * three-parameter throttle(): it is then asked once per event and the batch is refused at the first refusal, so the
     * events counted before that refusal stay counted although nothing is stored (the quota can be reached early).
     */
    private function allows(string $key, int $hits): bool
    {
        $coordination = app(Coordination::class);
        $max = (int) config('perysee.collect.rate_limit.max_attempts');
        $decay = (int) config('perysee.collect.rate_limit.decay_seconds');
        if ($coordination instanceof BatchThrottle) {
            return $coordination->throttleMany($key, $max, $decay, $hits);
        }
        for ($hit = 0; $hit < $hits; $hit++) {
            if (! $coordination->throttle($key, $max, $decay)) {
                return false;
            }
        }

        return true;
    }

    /** Answers a valid installation test; null when the site does not exist, so that the usual path refuses it. */
    private function probe(Request $request, string $publicId): ?Response
    {
        $site = Website::where('public_id', $publicId)->first();
        if (! $site || $site->deleting_at) {
            return null;
        }
        CollectionRejected::unless(app(Coordination::class)->throttle('probe:'.$site->id, 12, 60), RejectionCause::Quota, 429, $site);
        app(RejectionLog::class)->probe($site->id);

        return response('', 204, ['Access-Control-Allow-Origin' => '*', 'Access-Control-Expose-Headers' => ProbeToken::HEADER, ProbeToken::HEADER => $request->header(ProbeToken::HEADER), 'Vary' => 'Origin', 'Cache-Control' => 'no-store']);
    }

    /** Lets the administration, when served from another origin than the script, send its signed test. */
    public function preflight(): Response
    {
        return response('', 204, ['Access-Control-Allow-Origin' => '*', 'Access-Control-Allow-Methods' => 'POST', 'Access-Control-Allow-Headers' => 'Content-Type, '.ProbeToken::HEADER, 'Access-Control-Max-Age' => '600', 'Vary' => 'Origin', 'Cache-Control' => 'no-store']);
    }
}
