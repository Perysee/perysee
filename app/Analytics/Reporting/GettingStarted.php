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

use App\Analytics\Diagnostics\TrackerCheck;
use App\Models\Website;
use App\Support\Ui;
use Illuminate\Support\Facades\DB;

/**
 * The four steps of a new site (created, script installed, first view received, first goal), read from what the
 * application already keeps, and the snippet to install while waiting for the first visit. Nothing is stored.
 */
class GettingStarted
{
    public const TOTAL = 4;

    public function __construct(private TrackerCheck $check) {}

    /**
     * @return array{gettingStarted: array{done: int, total: int, steps: list<array{key: string, label: string, done: bool}>}, snippet: array{code: string, guide_url: string, setup_url: string}}
     */
    public function for(Website $site): array
    {
        $received = $site->first_collected_at !== null;
        // The script is installed once anything from it reached the collector: accepted events, or refusals of this site.
        $installed = $received || collect($this->check->for($site)['rejections'])->contains(fn (array $rejection): bool => ! $rejection['approximate'] && ($rejection['hits'] ?? 0) > 0);
        $steps = [
            ['key' => 'created', 'label' => __('Site created'), 'done' => true],
            ['key' => 'installed', 'label' => __('Script installed'), 'done' => $installed],
            ['key' => 'view', 'label' => __('First view received'), 'done' => $received],
            ['key' => 'goal', 'label' => __('First goal'), 'done' => DB::table('goals')->where('website_id', $site->id)->exists()],
        ];

        return [
            'gettingStarted' => ['done' => count(array_filter(array_column($steps, 'done'))), 'total' => self::TOTAL, 'steps' => $steps],
            'snippet' => ['code' => Ui::snippet($site), 'guide_url' => route('guides.show', 'tracking', false), 'setup_url' => route('sites.onboarding', $site, false)],
        ];
    }
}
