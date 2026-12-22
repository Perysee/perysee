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

/** Maps the source of a session (as the reports name it) to one of the channels of the funnel breakdown. */
interface FunnelChannelResolver
{
    public const CHANNELS = ['Search', 'AI assistants', 'Direct', 'Social', 'Referral', 'Email'];

    /** @return string one of {@see self::CHANNELS} */
    public function channelOf(string $source): string;
}
