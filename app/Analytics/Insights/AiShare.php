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

namespace App\Analytics\Insights;

use App\Analytics\Ingestion\Sources;
use App\Analytics\Reporting\RowTrends;
use App\Models\Website;

/** Sources: the share of the views that come from AI assistants, stacked by assistant. */
final class AiShare extends Insight
{
    /** The share of the views, in percent, from which it is worth a sentence. */
    public const MIN_SHARE = 10;

    /** Views from assistants under which a share says nothing. */
    public const MIN_VIEWS = 20;

    /**
     * @param  int  $ai  the views from AI assistants
     * @param  int  $total  the views from every source
     * @return array<string, mixed>|null
     */
    public function __invoke(Website $site, array $period, int $ai, int $total): ?array
    {
        if (($period['source_group'] ?? 'all') === 'ai' || ! empty($period['provider']) || isset($period['filters']['source']) || $ai < self::MIN_VIEWS || $total <= 0) {
            return null;
        }
        $share = $ai / $total * 100;
        if ($share < self::MIN_SHARE) {
            return null;
        }
        $trends = app(RowTrends::class);
        $days = $trends->days($period);
        $keys = array_column(Sources::PROVIDERS, 'key');
        $counts = $trends->series($site, $period, 'source', $keys);
        $series = [];
        foreach (Sources::PROVIDERS as $provider) {
            if (array_sum($counts[$provider['key']]) > 0) {
                $series[] = ['key' => $provider['key'], 'label' => $provider['label'], 'data' => self::points($days, $counts[$provider['key']])];
            }
        }
        $every = (int) round(100 / $share);
        $title = $every >= 2 && $every <= 10
            ? __('1 view in :count comes from an AI assistant', ['count' => $every])
            : __(':percent% of views come from AI assistants', ['percent' => (int) round($share)]);

        return self::make('ai-share', $title,
            __(':count views in :days days, day by day.', ['count' => self::number($ai), 'days' => count($days)]),
            'stacked', $series,
            ['label' => __('Filter on AI assistants'), 'url' => self::link($site, $period, 'sources', ['source_group' => 'ai'])]);
    }
}
