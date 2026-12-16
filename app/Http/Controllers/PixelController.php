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

use App\Analytics\Pixels\PixelStats;
use App\Models\Pixel;
use App\Models\Website;
use App\Support\AccessLog;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Response;

/**
 * The tracking pixels of a site (COL-13), and the list of all of them in the workspace. Those who see the setup of a
 * site read its pixels and copy their code; those who manage its measurement create and revoke them.
 */
final class PixelController extends Controller
{
    /** Active pixels per site: plenty for e-mails and pages, and a bound on what one site can create. */
    public const MAX_ACTIVE = 50;

    /** The former page of the pixels: they are managed from the e-mail section now. */
    public function index(Website $website): RedirectResponse
    {
        $this->authorizeSite('seeSetup', $website);

        return redirect()->route('sites.emails', $website);
    }

    /**
     * What the e-mail section shows of the pixels of a site, for one who sees its setup: each pixel with its loads
     * over the last days, and the links to create, revoke or attest for one who manages its measurement.
     */
    public static function sitePixels(Website $website, PixelStats $stats): array
    {
        $pixels = Pixel::query()->where('website_id', $website->id)->orderByRaw('revoked_at is null desc')->latest('id')->get();
        $from = now($website->timezone)->subDays(PixelStats::DAYS - 1)->toDateString();
        $numbers = $stats->for($pixels->pluck('id')->all(), $pixels->mapWithKeys(fn (Pixel $pixel): array => [$pixel->id => $from])->all());
        $canManage = Gate::allows('manageMeasurement', $website);

        return [
            'pixels' => $pixels->map(fn (Pixel $pixel): array => self::present($pixel, $numbers[$pixel->id], $canManage ? route('sites.pixels.revoke', [$website, $pixel], false) : null) + [
                'consent_url' => $canManage && $pixel->purpose === 'email' && $pixel->revoked_at === null ? route('sites.pixels.consent', [$website, $pixel], false) : null,
            ])->all(),
            'pixelBase' => rtrim(url('/'), '/'),
            'period' => ['from' => $from, 'to' => now($website->timezone)->toDateString(), 'days' => PixelStats::DAYS],
            'createUrl' => $canManage ? route('sites.pixels.store', $website, false) : null,
            'consentRequired' => (bool) $website->consent_required,
            'activeLimit' => self::MAX_ACTIVE,
        ];
    }

    public function store(Request $request, Website $website): RedirectResponse
    {
        $this->authorizeSite('manageMeasurement', $website);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'purpose' => ['required', Rule::in(Pixel::PURPOSES)],
            'records' => ['required', Rule::in(Pixel::RECORDS)],
            'event_name' => ['required_if:records,event', 'nullable', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9_.:-]*$/D'],
            'path' => ['required_if:records,pageview', 'nullable', 'string', 'max:512', 'regex:/^\/(?!\/)/'],
            ...self::CONSENT_RULES,
        ], self::CONSENT_MESSAGES + ['event_name.regex' => __('Start with a letter; then letters, digits, _ . : or -.'), 'path.regex' => __('A path starts with a single /.')]);
        if (Pixel::query()->where('website_id', $website->id)->whereNull('revoked_at')->count() >= self::MAX_ACTIVE) {
            return back()->withErrors(['name' => __('This site has :count active pixels: revoke one first.', ['count' => self::MAX_ACTIVE])]);
        }
        $pageview = $data['records'] === 'pageview';
        $pixel = Pixel::create([
            'website_id' => $website->id, 'created_by' => $request->user()->id, 'token' => Pixel::newToken(), 'name' => trim($data['name']),
            'purpose' => $data['purpose'], 'records' => $data['records'],
            'event_name' => $pageview ? null : $data['event_name'], 'path' => $pageview ? $data['path'] : null,
        ]);
        if ($pixel->purpose === 'email' && $request->boolean('recipient_consent')) {
            $this->attest($request, $website, $pixel, $data['consent_source']);
        }

        return redirect()->route('sites.emails', $website)->with('status', __('Pixel ":name" created. Copy its code below.', ['name' => $pixel->name]));
    }

    public function revoke(Website $website, int $pixel): RedirectResponse
    {
        $this->authorizeSite('manageMeasurement', $website);
        $model = Pixel::query()->where('website_id', $website->id)->findOrFail($pixel);
        $model->revoked_at ??= now();
        $model->save();

        return redirect()->route('sites.emails', $website)->with('status', __('Pixel revoked: its loads are no longer recorded.'));
    }

    /**
     * Attests that the recipients of an e-mail pixel agreed to the measurement of their opens, or withdraws it. Only
     * the sender can know it: Perysee records who said so, when and where the recipients agreed, in the access log too.
     */
    public function consent(Request $request, Website $website, int $pixel): RedirectResponse
    {
        $this->authorizeSite('manageMeasurement', $website);
        $model = Pixel::query()->where('website_id', $website->id)->whereNull('revoked_at')->findOrFail($pixel);
        abort_unless($model->purpose === 'email', 422);
        $data = $request->validate(self::CONSENT_RULES, self::CONSENT_MESSAGES);
        if ($request->boolean('recipient_consent')) {
            $this->attest($request, $website, $model, $data['consent_source']);

            return redirect()->route('sites.emails', $website)->with('status', __('Consent attested: the loads of ":name" are measured with the consent of its recipients.', ['name' => $model->name]));
        }
        $model->update(['consent_basis' => 'none', 'consent_attested_by' => null, 'consent_attested_at' => null, 'consent_source' => null]);
        AccessLog::record(AccessLog::PIXEL_CONSENT, $request->user(), $request, ['site' => $website->id, 'pixel' => $model->id, 'basis' => 'none']);

        return redirect()->route('sites.emails', $website)->with('status', __('Consent withdrawn for ":name".', ['name' => $model->name]));
    }

    private const CONSENT_RULES = [
        'recipient_consent' => ['sometimes', 'boolean'],
        'consent_source' => ['exclude_unless:recipient_consent,true,1', 'required', 'string', 'max:160'],
    ];

    private const CONSENT_MESSAGES = ['consent_source.required' => 'Say where the recipients agreed, e.g. the signup form of the newsletter.'];

    private function attest(Request $request, Website $website, Pixel $pixel, string $source): void
    {
        $pixel->update(['consent_basis' => 'recipient', 'consent_attested_by' => $request->user()->id, 'consent_attested_at' => now(), 'consent_source' => trim($source)]);
        AccessLog::record(AccessLog::PIXEL_CONSENT, $request->user(), $request, ['site' => $website->id, 'pixel' => $pixel->id, 'basis' => 'recipient']);
    }

    /** The pixels of every site where the person sees the setup. */
    public function workspace(Request $request, PixelStats $stats): Response
    {
        $sites = $request->user()->websites()->whereNull('deleting_at')->get()
            ->filter(fn (Website $site): bool => Gate::allows('seeSetup', $site))->keyBy('id');
        $pixels = Pixel::query()->whereIn('website_id', $sites->keys())->whereNull('revoked_at')->orderBy('website_id')->latest('id')->get();
        $from = $pixels->mapWithKeys(fn (Pixel $pixel): array => [$pixel->id => now($sites[$pixel->website_id]->timezone)->subDays(PixelStats::DAYS - 1)->toDateString()])->all();
        $numbers = $stats->for($pixels->pluck('id')->all(), $from);

        return Ui::render('pixels', [
            'pixels' => $pixels->map(fn (Pixel $pixel): array => self::present($pixel, $numbers[$pixel->id], null) + [
                'site' => ['id' => $pixel->website_id, 'name' => $sites[$pixel->website_id]->name, 'url' => route('sites.emails', $pixel->website_id, false)],
            ])->values()->all(),
            'pixelSites' => $sites->values()->map(fn (Website $site): array => ['id' => $site->id, 'name' => $site->name, 'url' => route('sites.emails', $site, false)])->all(),
            'days' => PixelStats::DAYS,
        ]);
    }

    /** @param  array{loads: int, proxied: int, last: ?string, days: array<string, int>, campaigns: list<array{campaign: string, loads: int}>}  $numbers */
    private static function present(Pixel $pixel, array $numbers, ?string $revokeUrl): array
    {
        return [
            'id' => $pixel->id, 'name' => $pixel->name, 'purpose' => $pixel->purpose, 'records' => $pixel->records,
            'event_name' => $pixel->event_name, 'path' => $pixel->path, 'token' => $pixel->token,
            'created_at' => $pixel->created_at?->toIso8601String(), 'revoked_at' => $pixel->revoked_at?->toIso8601String(),
            'loads' => $numbers['loads'], 'proxied' => $numbers['proxied'], 'last_load' => $numbers['last'],
            'days' => $numbers['days'], 'campaigns' => $numbers['campaigns'],
            'revoke_url' => $pixel->revoked_at === null ? $revokeUrl : null,
            'consent' => [
                'basis' => $pixel->consent_basis, 'source' => $pixel->consent_source,
                'attested_at' => $pixel->consent_attested_at?->toIso8601String(),
            ],
        ];
    }

    private function authorizeSite(string $ability, Website $website): void
    {
        abort_if($website->deleting_at, 404);
        Gate::authorize($ability, $website);
    }
}
