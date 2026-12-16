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

namespace App\Analytics\Audit\Checks;

use App\Analytics\Audit\AuditContext;
use App\Analytics\Audit\Finding;
use Illuminate\Support\Facades\DB;

/**
 * Tracking pixels in e-mails (COL-13). Whether an e-mail was opened says something about its recipient, so the CNIL
 * asks for their consent before measuring it; a pixel cannot ask, so the sender must. The CNIL profile raises a point
 * of attention for every active e-mail pixel whose sender has not attested that the recipients agreed; the generic
 * profile states them. Pixels in pages are measured like the
 * tracker, without an identifier, and are not counted here.
 */
final class PixelConsentCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'sites.pixel_consent';
    }

    public function run(AuditContext $context): Finding
    {
        $query = DB::table('pixels')->join('websites', 'websites.id', '=', 'pixels.website_id')->whereNull('websites.deleting_at')
            ->whereNull('pixels.revoked_at')->where('pixels.purpose', 'email')->where('pixels.consent_basis', '!=', 'recipient')->where('websites.consent_required', false);
        if ($context->site !== null) {
            $query->where('pixels.website_id', $context->site->id);
        }
        $count = $query->count();
        $value = trans_choice('{0} no e-mail pixel without attested consent|{1} 1 active e-mail pixel without attested consent|[2,*] :count active e-mail pixels without attested consent', $count, ['count' => $count]);
        $url = $context->site !== null ? route('sites.pixels', $context->site, false) : route('pixels', [], false);
        if ($count === 0) {
            return $this->finding(Finding::OK, __('E-mail pixels'), $value, __('No pixel measures whether an e-mail was opened without the attested consent of its recipients.'), null, $url);
        }
        $cnil = $context->profile->cnil !== null;

        return $this->finding(
            $cnil ? Finding::ATTENTION : Finding::OK,
            __('E-mail pixels'),
            $value,
            $cnil
                ? __('The CNIL asks for the consent of each recipient before measuring whether an e-mail was opened. Collect it when people subscribe, put these pixels only in e-mails sent to those who agreed, then attest it on each pixel.')
                : __('Measuring whether an e-mail was opened can need the consent of its recipient, depending on the law that applies to them.'),
            $cnil ? __('no e-mail pixel without attested consent') : null,
            $url,
        );
    }
}
