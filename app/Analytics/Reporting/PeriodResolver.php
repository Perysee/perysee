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

namespace App\Analytics\Reporting;

use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class PeriodResolver
{
    public function period(Request $request, Website $site): array
    {
        $input = $request->validate([
            'period' => ['sometimes', 'in:today,7d,30d,12m'],
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
            'dimension' => ['sometimes', 'in:path,entry_path,exit_path,source,campaign,device,event,country,browser,device_brand'],
            'source_group' => ['sometimes', 'in:all,ai'], 'provider' => ['nullable', 'in:chatgpt,claude,perplexity,gemini,copilot,grok'],
            'value' => ['nullable', 'string', 'max:512'], 'granularity' => ['sometimes', 'in:day,hour'],
            'compare' => ['sometimes', 'in:previous,off'],
        ]);
        $today = now($site->timezone)->startOfDay();
        $days = match ($input['period'] ?? '7d') {
            // `today` is the current local calendar day, read by hour; `12m` is 365 local days ending today, one bucket per day.
            'today' => 0, '30d' => 29, '12m' => 364, default => 6
        };
        $from = $input['from'] ?? $today->copy()->subDays($days)->toDateString();
        $to = $input['to'] ?? $today->toDateString();

        return array_merge($this->fromRange($site, $from, $to, $input['granularity'] ?? null), ['filters' => app(Filters::class)->parse($request), 'source_group' => $input['source_group'] ?? 'all', 'provider' => $input['provider'] ?? null, 'compare' => ($input['compare'] ?? null) === 'previous' ? 'previous' : null]);
    }

    /**
     * A period of whole local days without filters, as period() builds it from a request: from and to are local dates
     * (Y-m-d), start and end the UTC bounds [start, end). By default one day is read by hour, several by day.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException for an unordered range, one longer than three years or ending after today, or hours
     *                             over more than one day.
     */
    public function fromRange(Website $site, string $from, string $to, ?string $granularity = null): array
    {
        $today = now($site->timezone)->startOfDay();
        $start = Carbon::createFromFormat('!Y-m-d', $from, $site->timezone);
        $end = Carbon::createFromFormat('!Y-m-d', $to, $site->timezone);
        if ($start->gt($end) || $end->gt($today) || $start->diffInDays($end) > 1095) {
            throw ValidationException::withMessages(['from' => 'Choose an ordered date range of at most three years, ending today or earlier.']);
        }
        if (($granularity ?? 'day') === 'hour' && $from !== $to) {
            throw ValidationException::withMessages(['granularity' => 'Hourly reports require one local calendar day.']);
        }

        return ['from' => $from, 'to' => $to, 'start' => $start->copy()->utc(), 'end' => $end->copy()->addDay()->utc(), 'granularity' => $granularity ?? ($from === $to ? 'hour' : 'day'), 'filters' => [], 'source_group' => 'all', 'provider' => null, 'compare' => null];
    }

    /**
     * The period of the same length that ends the day before $period starts, with the same filters.
     *
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>
     */
    public function previousPeriod(array $period, Website $site): array
    {
        $start = Carbon::createFromFormat('!Y-m-d', $period['from'], $site->timezone);
        $end = Carbon::createFromFormat('!Y-m-d', $period['to'], $site->timezone);
        $days = (int) $start->diffInDays($end) + 1;
        $previousEnd = $start->copy()->subDay();
        $previousStart = $previousEnd->copy()->subDays($days - 1);

        return [
            'from' => $previousStart->toDateString(), 'to' => $previousEnd->toDateString(),
            'start' => $previousStart->copy()->utc(), 'end' => $previousEnd->copy()->addDay()->utc(),
            'granularity' => $days === 1 ? 'hour' : 'day',
        ] + $period;
    }
}
