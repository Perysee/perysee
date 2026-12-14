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

namespace App\Modules\Reports;

use App\Modules\Contracts\ReportSource;
use Illuminate\Support\Carbon;

/**
 * "core.traffic": what a digest needs from the Core, read through ModuleReports from the consolidated statistics:
 * pageviews, sessions ("Not measured" when the site did not measure them), custom events and the conversions of the
 * active goals over the period, in the site's time zone.
 */
final class CoreTrafficSource implements ReportSource
{
    public function label(): string
    {
        return 'Traffic';
    }

    public function sections(int $siteId, Carbon $from, Carbon $to): array
    {
        // Through the module read facade, so a digest shows the figures of the interface.
        $reports = app(ModuleReports::class)->for(ReportSources::CORE);
        $totals = $reports->totals($siteId, $from, $to);
        if ($totals === []) {
            return [];
        }
        $sections = [new ReportSection('Traffic', [
            ['label' => 'Pageviews', 'value' => $totals['pageviews']],
            ['label' => 'Sessions', 'value' => $totals['sessions'] ?? 'Not measured'],
            ['label' => 'Custom events', 'value' => $totals['custom_events']],
        ])];
        $rows = [];
        foreach ($reports->goals($siteId, $from, $to) as $goal) {
            if (($goal['conversions'] ?? 0) > 0) {
                $rows[] = ['label' => $goal['name'], 'value' => $goal['conversions']];
            }
        }
        if ($rows !== []) {
            $sections[] = new ReportSection('Goal conversions', $rows);
        }

        return $sections;
    }
}
