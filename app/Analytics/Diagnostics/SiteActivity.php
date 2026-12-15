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

namespace App\Analytics\Diagnostics;

use App\Models\Website;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Tells, for a list of sites, when each last received an event and whether it went quiet.
 * One grouped read for the whole list, whatever the number of sites (a page, or the sidebar).
 */
class SiteActivity
{
    /** Adds `last_event_at`, `silent` and `verify_url` to every site of the page. */
    public static function annotate(LengthAwarePaginator $sites): void
    {
        $items = collect($sites->items());
        $last = self::lastEvents($items);
        foreach ($items as $site) {
            /** @var Website $site */
            $at = $last[$site->id] ?? null;
            $site->setAttribute('last_event_at', $at?->toIso8601String());
            $site->setAttribute('silent', self::isSilent($site, $at));
            $site->setAttribute('verify_url', route('sites.verify', $site, false));
        }
    }

    /**
     * What the sidebar flags: a site that was never heard, or one that went quiet. Demonstration data is never waiting.
     *
     * @param  Collection<int, Website>  $sites
     * @return array<int, 'waiting'|'silent'|null>
     */
    public static function states(Collection $sites): array
    {
        // Shown on every page and measured in days: read at most once a minute for the same list of sites.
        $ids = $sites->pluck('id')->sort()->values()->all();
        $last = collect(Cache::remember('site-activity:'.sha1(implode(',', $ids)), 60, fn (): array => self::lastEvents($sites)->map(fn (Carbon $at): string => $at->toIso8601String())->all()))
            ->map(fn (string $at): Carbon => Carbon::parse($at)->utc());

        return $sites->mapWithKeys(fn (Website $site): array => [$site->id => match (true) {
            self::isSilent($site, $last[$site->id] ?? null) => 'silent',
            $site->first_collected_at === null && ! $site->is_demo && ! isset($last[$site->id]) => 'waiting',
            default => null,
        }])->all();
    }

    /** Quiet only after having been heard: a site never measured is "waiting", which has its own prompt. */
    public static function isSilent(Website $site, ?Carbon $lastEventAt): bool
    {
        if ($lastEventAt === null) {
            return $site->first_collected_at !== null;
        }

        return $lastEventAt->lt(now('UTC')->subDays(max(1, (int) config('perysee.silent_site_days', 3))));
    }

    /**
     * @param  Collection<int, Website>  $sites
     * @return Collection<int, Carbon>
     */
    public static function lastEvents(Collection $sites): Collection
    {
        if ($sites->isEmpty()) {
            return collect();
        }

        return DB::table('events')->whereIn('website_id', $sites->pluck('id'))->groupBy('website_id')
            ->selectRaw('website_id, max(received_at) as last_at')->pluck('last_at', 'website_id')
            ->map(fn (string $at): Carbon => Carbon::parse($at, 'UTC'));
    }
}
