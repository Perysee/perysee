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

use App\Analytics\Reporting\Channels;

/** The channel of a funnel entry, by the same classification as the Sources report (Channels). */
class FunnelChannels implements FunnelChannelResolver
{
    public static function resolver(): FunnelChannelResolver
    {
        return new self;
    }

    public function channelOf(string $source): string
    {
        $label = Channels::label(Channels::classify($source));

        return in_array($label, self::CHANNELS, true) ? $label : 'Referral';
    }
}
