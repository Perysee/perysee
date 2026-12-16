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
use App\Analytics\Reporting\Reports;
use App\Models\Website;
use App\Support\Ui;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Response;

/**
 * The e-mail section of a site: what its e-mails bring, read from the loads of its e-mail pixels (COL-13) and from
 * the visits of their links, matched by campaign (?c= of the pixel, utm_campaign of the link); then the pixels
 * themselves, for one who sees the setup. The links page builds addresses with UTM tags, measured with no pixel.
 */
final class EmailController extends Controller
{
    public function index(Request $request, Website $website, Reports $reports, PixelStats $stats): Response
    {
        $this->authorizeSite($website);
        $period = $reports->period($request, $website);
        $report = $stats->emails($website->id, $period['from'], $period['to']);
        $visits = [];
        if ($report['campaigns'] !== []) {
            foreach ($reports->dimensionReport($website, $period, 'campaign')['data'] as $row) {
                $visits[(string) $row['value']] = (int) $row['count'];
            }
        }
        $report['campaigns'] = array_map(fn (array $row): array => $row + ['visits' => $row['campaign'] === '' ? null : ($visits[$row['campaign']] ?? 0)], $report['campaigns']);

        return Ui::render('sites.emails', [
            'website' => $website,
            'period' => $period,
            'emailReport' => $report,
            'pixelPage' => Gate::allows('seeSetup', $website) ? PixelController::sitePixels($website, $stats) : null,
        ]);
    }

    public function links(Website $website): Response
    {
        $this->authorizeSite($website);

        return Ui::render('sites.email-links', ['website' => $website]);
    }

    private function authorizeSite(Website $website): void
    {
        abort_if($website->deleting_at, 404);
        Gate::authorize('view', $website);
    }
}
