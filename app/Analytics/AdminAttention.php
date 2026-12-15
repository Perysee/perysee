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

namespace App\Analytics;

use App\Updates\AvailableUpdates;
use Illuminate\Http\Request;

/**
 * What an administrator should look at, computed once per request: the sidebar and the home page both ask.
 */
class AdminAttention
{
    private const MEMO = 'perysee.admin_attention';

    public function __construct(private readonly InstanceHealth $health) {}

    /**
     * Nothing for a visitor or a member.
     *
     * @return list<array{code: string, message: string}>
     */
    public function for(Request $request): array
    {
        return $request->user()?->is_admin ? $this->all($request) : [];
    }

    /**
     * Whoever asks: for a screen that already checked the right to see it.
     *
     * @return list<array{code: string, message: string}>
     */
    public function all(Request $request): array
    {
        return $this->state($request)['attention'];
    }

    /**
     * The newer versions for the badge of the bar, read with the attention list: administrators only.
     *
     * @return ?array{core: ?string, modules: int}
     */
    public function updates(Request $request): ?array
    {
        return $request->user()?->is_admin ? app(AvailableUpdates::class)->fromSummary($this->state($request)['updates']) : null;
    }

    /** @return array{attention: list<array{code: string, message: string}>, updates: mixed} */
    private function state(Request $request): array
    {
        if (! $request->attributes->has(self::MEMO)) {
            $request->attributes->set(self::MEMO, $this->health->adminState());
        }

        return $request->attributes->get(self::MEMO);
    }
}
