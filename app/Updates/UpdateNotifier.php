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

namespace App\Updates;

use App\Analytics\InstanceHealth;
use App\Models\User;
use App\Modules\BrandName;
use App\Modules\Notifications\Notification;
use App\Modules\Notifications\NotificationChannels;
use Illuminate\Support\Carbon;

/**
 * Tells the administrators about updates: a newer version (once per version), and what an update did. Messages go by
 * e-mail to every administrator (when the instance can send e-mail) and to the channels chosen in the update settings.
 * Sending never throws: a channel that fails is logged by NotificationChannels.
 */
final class UpdateNotifier
{
    public const STATE = 'update_notices';

    /** An update result older than this is not announced: it was seen on the page long ago. */
    private const RESULT_HOURS = 24;

    public function __construct(
        private readonly InstanceHealth $health,
        private readonly AvailableUpdates $updates,
        private readonly UpdatePolicy $policy,
        private readonly NotificationChannels $channels,
        private readonly UpdateStatus $status,
    ) {}

    /** Announces the newer versions nobody was told about yet; says how many notices were sent. */
    public function announce(): int
    {
        $this->updates->remember();
        $notices = $this->notices();
        $sent = 0;
        $core = $this->updates->core();
        if ($core !== null && ($notices['core'] ?? null) !== $core->version()) {
            $automatic = ! $this->status->managedByImage() && $this->policy->allows($this->currentVersion(), $core->version());
            $this->send(new Notification(
                "{$this->app()} {$core->version()} is available",
                "{$this->app()} {$core->version()} is available (installed: {$this->currentVersion()}).\n\n"
                    .($automatic ? "It will be installed automatically during the next update window.\n" : "Install it from Settings > Updates.\n")
                    .($core->notesUrl !== null ? "What changed: {$core->notesUrl}\n" : ''),
                'info',
                route('settings.updates', absolute: false),
            ));
            $notices['core'] = $core->version();
            $sent++;
        }
        $fresh = [];
        foreach ($this->updates->modules() as $id => $module) {
            if (($notices['module:'.$id] ?? null) !== $module['to']) {
                $fresh[$id] = $module;
                $notices['module:'.$id] = $module['to'];
            }
        }
        if ($fresh !== []) {
            $lines = array_map(fn (array $module): string => "- {$module['name']} {$module['from']} → {$module['to']}"
                .($module['catalog'] && $this->policy->allows($module['from'], $module['to']) ? ' (automatic)' : ''), $fresh);
            $this->send(new Notification(
                count($fresh) === 1 ? 'A module update is available' : count($fresh).' module updates are available',
                "New versions of modules installed on {$this->app()}:\n".implode("\n", $lines)."\n\nThe ones marked automatic are installed during the next update window; update the others from Settings > Modules.",
                'info',
                route('modules.index', absolute: false),
            ));
            $sent++;
        }
        if ($sent > 0) {
            $this->health->put(self::STATE, $notices);
        }

        return $sent;
    }

    /** Tells the outcome of the last update of the Core, once, when it is recent. */
    public function reportCoreResult(?Carbon $now = null): bool
    {
        $status = $this->status->current();
        $finished = is_string($status['finished_at'] ?? null) ? $status['finished_at'] : null;
        if ($finished === null || ! in_array($status['state'], ['succeeded', 'failed', 'needs_attention'], true)) {
            return false;
        }
        $notices = $this->notices();
        if (($notices['core_result'] ?? null) === $finished) {
            return false;
        }
        $notices['core_result'] = $finished;
        $this->health->put(self::STATE, $notices);
        if (Carbon::parse($finished)->lt(($now ?? now('UTC'))->copy()->subHours(self::RESULT_HOURS))) {
            return false;
        }
        $message = (string) ($status['message'] ?? '');
        $notification = match ($status['state']) {
            'succeeded' => new Notification("{$this->app()} was updated to ".($status['to'] ?? $this->currentVersion()), $message !== '' ? $message : 'The update succeeded.', 'info', route('settings.updates', absolute: false)),
            'failed' => new Notification("The update of {$this->app()} failed", "{$message}\n\nNothing was changed: the instance runs {$this->currentVersion()}. It is not tried again automatically; see Settings > Updates.", 'warning', route('settings.updates', absolute: false)),
            default => new Notification("The update of {$this->app()} needs attention", "{$message}\n\nThe instance stays in maintenance until an administrator restores it: see Settings > Updates.", 'critical', route('settings.updates', absolute: false)),
        };
        $this->send($notification);

        return true;
    }

    /** Tells what an automatic update of a module did. */
    public function reportModule(string $name, string $from, string $to, ?string $problem): void
    {
        $this->send($problem === null
            ? new Notification("Module {$name} was updated to {$to}", "{$name} was updated from {$from} to {$to} on {$this->app()}.", 'info', route('modules.index', absolute: false))
            : new Notification("Module {$name} could not be updated to {$to}", "{$problem}\n\nIt is not tried again automatically; see Settings > Modules.", 'warning', route('modules.index', absolute: false)));
    }

    /** Sends to every administrator by e-mail and to the chosen channels, each address once. */
    private function send(Notification $notification): void
    {
        $targets = [];
        foreach (User::query()->where('is_admin', true)->orderBy('id')->pluck('email') as $email) {
            $targets['core.mail|'.mb_strtolower((string) $email)] = ['core.mail', (string) $email];
        }
        foreach ($this->policy->channels() as $channel) {
            $targets[$channel['key'].'|'.mb_strtolower($channel['target'])] ??= [$channel['key'], $channel['target']];
        }
        foreach ($targets as [$key, $target]) {
            $this->channels->send($key, $target, $notification);
        }
    }

    /** @return array<string, string> */
    private function notices(): array
    {
        $notices = $this->health->get(self::STATE, []);

        return is_array($notices) ? $notices : [];
    }

    private function currentVersion(): string
    {
        return Version::normalize((string) config('perysee.version'));
    }

    private function app(): string
    {
        return app(BrandName::class)->for(null);
    }
}
