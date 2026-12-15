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

namespace App\Http\Controllers;

use App\Analytics\InstanceHealth;
use App\Modules\Notifications\NotificationChannels;
use App\Updates\AvailableUpdates;
use App\Updates\ReleaseFeed;
use App\Updates\UpdatePolicy;
use App\Updates\UpdateStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The administration side of updates. It never changes files: asking for an update only leaves a note that the
 * scheduler, which runs on the command line with its own limits, picks up within a minute.
 */
class InstanceUpdateController extends Controller
{
    public function check(Request $request, ReleaseFeed $feed): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        if (! $feed->enabled()) {
            throw ValidationException::withMessages(['update' => 'Update checks are disabled on this instance (PERYSEE_UPDATE_CHECK).']);
        }
        $state = $feed->refresh();
        if ($state['error'] !== null) {
            throw ValidationException::withMessages(['update' => $state['error']]);
        }
        app(AvailableUpdates::class)->remember();

        return back()->with('status', $feed->available() === null ? 'Perysee is up to date.' : 'A new version is available.');
    }

    public function request(Request $request, ReleaseFeed $feed, UpdateStatus $status, InstanceHealth $health): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $data = $request->validate(['password' => ['required', 'current_password'], 'dump' => ['required', 'in:auto,native,php']]);
        $release = $feed->available();
        if ($release === null) {
            throw ValidationException::withMessages(['update' => 'There is no newer release to install. Check for updates first.']);
        }
        if (in_array($status->current()['state'], ['running', 'needs_attention'], true)) {
            throw ValidationException::withMessages(['update' => 'An update is running or needs attention first.']);
        }
        $heartbeat = $health->get('heartbeat');
        if ($heartbeat === null || now('UTC')->diffInMinutes($heartbeat, true) >= 10) {
            throw ValidationException::withMessages(['update' => 'The scheduler is not running, so nobody would start the update. Fix the cron first, or run `php artisan perysee:update` in a terminal.']);
        }
        $status->request($release->tag, $data['dump'], $request->user()->id);

        return back()->with('status', "Update to {$release->version()} requested. It starts within a minute; the site is unavailable for its duration.");
    }

    /** The automatic updates: which versions install alone, when, and who else is told. */
    public function policy(Request $request, UpdatePolicy $policy, NotificationChannels $channels): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $keys = array_column($channels->available(), 'key');
        $data = $request->validate([
            'mode' => ['required', Rule::in(UpdatePolicy::MODES)],
            'hour' => ['required', 'integer', 'between:0,23'],
            'channels' => ['array', 'max:10'],
            'channels.*.key' => ['required', 'string', Rule::in($keys)],
            'channels.*.target' => ['required', 'string', 'max:320'],
        ]);
        foreach ($data['channels'] ?? [] as $index => $channel) {
            if ($channel['key'] === 'core.mail' && filter_var(trim($channel['target']), FILTER_VALIDATE_EMAIL) === false) {
                throw ValidationException::withMessages(["channels.{$index}.target" => 'Give an e-mail address.']);
            }
        }
        $policy->save($policy->forced() ? $policy->mode() : $data['mode'], (int) $data['hour'], $data['channels'] ?? []);

        return back()->with('status', 'Automatic update settings saved.');
    }

    public function cancel(Request $request, UpdateStatus $status): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $status->clearRequest();

        return back()->with('status', 'The update request was cancelled.');
    }
}
