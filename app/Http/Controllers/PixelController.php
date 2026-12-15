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

    public function index(Website $website, PixelStats $stats): Response
    {
        $this->authorizeSite('seeSetup', $website);
        $pixels = Pixel::query()->where('website_id', $website->id)->orderByRaw('revoked_at is null desc')->latest('id')->get();
        $from = now($website->timezone)->subDays(PixelStats::DAYS - 1)->toDateString();
        $numbers = $stats->for($pixels->pluck('id')->all(), $pixels->mapWithKeys(fn (Pixel $pixel): array => [$pixel->id => $from])->all());
        $canManage = Gate::allows('manageMeasurement', $website);

        return Ui::render('sites.pixels', [
            'website' => $website,
            'pixels' => $pixels->map(fn (Pixel $pixel): array => self::present($pixel, $numbers[$pixel->id], $canManage ? route('sites.pixels.revoke', [$website, $pixel], false) : null))->all(),
            'pixelBase' => rtrim(url('/'), '/'),
            'period' => ['from' => $from, 'to' => now($website->timezone)->toDateString(), 'days' => PixelStats::DAYS],
            'createUrl' => $canManage ? route('sites.pixels.store', $website, false) : null,
            'consentRequired' => (bool) $website->consent_required,
            'activeLimit' => self::MAX_ACTIVE,
        ]);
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
        ], ['event_name.regex' => __('Start with a letter; then letters, digits, _ . : or -.'), 'path.regex' => __('A path starts with a single /.')]);
        if (Pixel::query()->where('website_id', $website->id)->whereNull('revoked_at')->count() >= self::MAX_ACTIVE) {
            return back()->withErrors(['name' => __('This site has :count active pixels: revoke one first.', ['count' => self::MAX_ACTIVE])]);
        }
        $pageview = $data['records'] === 'pageview';
        $pixel = Pixel::create([
            'website_id' => $website->id, 'created_by' => $request->user()->id, 'token' => Pixel::newToken(), 'name' => trim($data['name']),
            'purpose' => $data['purpose'], 'records' => $data['records'],
            'event_name' => $pageview ? null : $data['event_name'], 'path' => $pageview ? $data['path'] : null,
        ]);

        return redirect()->route('sites.pixels', $website)->with('status', __('Pixel ":name" created. Copy its code below.', ['name' => $pixel->name]));
    }

    public function revoke(Website $website, int $pixel): RedirectResponse
    {
        $this->authorizeSite('manageMeasurement', $website);
        $model = Pixel::query()->where('website_id', $website->id)->findOrFail($pixel);
        $model->revoked_at ??= now();
        $model->save();

        return redirect()->route('sites.pixels', $website)->with('status', __('Pixel revoked: its loads are no longer recorded.'));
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
                'site' => ['id' => $pixel->website_id, 'name' => $sites[$pixel->website_id]->name, 'url' => route('sites.pixels', $pixel->website_id, false)],
            ])->values()->all(),
            'pixelSites' => $sites->values()->map(fn (Website $site): array => ['id' => $site->id, 'name' => $site->name, 'url' => route('sites.pixels', $site, false)])->all(),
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
        ];
    }

    private function authorizeSite(string $ability, Website $website): void
    {
        abort_if($website->deleting_at, 404);
        Gate::authorize($ability, $website);
    }
}
