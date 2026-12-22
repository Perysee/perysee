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

use App\Models\Website;

/**
 * "Worth knowing" of a funnel report: the step that loses the most sessions, when it loses enough of them to be
 * worth a sentence. A fixed rule over the result of the report, nothing else.
 */
class FunnelWorth
{
    /** Fewer sessions lost at the worst step than this and nothing is said. */
    public const MIN_LOST = 20;

    /**
     * @param  array<string, mixed>  $payload  the report request
     * @param  array<string, mixed>  $result  the finished funnel result
     * @return array<string, mixed>|null
     */
    public function for(Website $site, array $payload, array $result): ?array
    {
        $worst = null;
        foreach ($result['steps'] ?? [] as $i => $step) {
            if (isset($result['steps'][$i + 1]) && ($worst === null || $step['abandoned'] > $result['steps'][$worst]['abandoned'])) {
                $worst = $i;
            }
        }
        if ($worst === null || $result['steps'][$worst]['abandoned'] < self::MIN_LOST) {
            return null;
        }
        $step = $result['steps'][$worst];
        $next = $result['steps'][$worst + 1];
        $definition = $payload['steps'][$worst];
        $kept = ['key' => 'kept', 'label' => __('Reached :step', ['step' => $next['label']])];
        $lost = ['key' => 'lost', 'label' => __('Left after :step', ['step' => $step['label']])];

        return [
            'key' => 'funnel-step-to-fix',
            'title' => __(':step is the step to fix', ['step' => $step['label']]),
            'body' => __(':count sessions get to :step and go no further.', ['count' => number_format($step['abandoned']), 'step' => $step['label']]),
            'chart' => ['type' => 'split', 'series' => [$kept + ['value' => $next['count']], $lost + ['value' => $step['abandoned']]], 'legend' => [$kept, $lost]],
            'action' => ['label' => __('See the paths of these :count', ['count' => number_format($step['abandoned'])]), 'url' => JourneyLinks::to($site, 'sites.journeys', JourneyLinks::period($payload) + ['start_type' => $definition['type'], 'start_value' => $definition['value']])],
        ];
    }
}
