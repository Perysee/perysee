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

namespace App\Mail\Outbox;

use App\Analytics\InstanceHealth;
use App\Mail\InstanceMailer;
use App\Mail\MailNotSent;
use App\Mail\MailSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the outgoing queue (ADR 016), from the tick, never from a request.
 *
 * - Idle cost: a cache marker says that something waits. Without it a pass stops before any query; the pass that
 *   finds the queue empty clears it, and the hourly purge sets it again if a message waits without it.
 * - Cap: at most the hourly cap of the mail settings in the last sixty minutes, counted from the sent messages.
 * - Retries: a connection or other failure is tried again after 5 minutes, 30 minutes, then 2 hours, then given up.
 *   An authentication or sender failure means the settings are wrong, not the message: it stays pending without
 *   counting an attempt, and the whole queue stops until an administrator saves the mail settings or sends a test
 *   message that leaves.
 * - Delivery is at least once: a process killed between the send and the update can send a message twice.
 */
final class OutboxDelivery
{
    public const MARKER = 'perysee:outbox:pending';

    public const SUSPENDED = 'mail_queue_suspended';

    public const CAPPED = 'mail_queue_capped_at';

    /** Minutes before the next attempt, after the first, second and third failure. */
    public const RETRY_MINUTES = [5, 30, 120];

    private const STOPPING = ['authentication', 'sender_rejected'];

    public function __construct(
        private readonly MailTypes $types,
        private readonly InstanceMailer $mailer,
        private readonly MailSettings $settings,
        private readonly InstanceHealth $state,
    ) {}

    /** @return array{sent: int, failed: int, retried: int} */
    public function run(int $limit): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'retried' => 0];
        if (! Cache::get(self::MARKER)) {
            return $result;
        }
        $lock = Cache::lock('perysee:outbox:run', 600);
        if (! $lock->get()) {
            return $result;
        }
        try {
            if ($this->state->get(self::SUSPENDED) !== null) {
                return $result;
            }
            $now = now('UTC');
            $due = DB::table('outgoing_mail')->where('status', 'pending')->where('next_attempt_at', '<=', $now)->orderBy('next_attempt_at')->orderBy('id');
            $room = $this->settings->hourlyCap() - DB::table('outgoing_mail')->where('sent_at', '>', $now->copy()->subHour())->count();
            $rows = $room > 0 ? (clone $due)->limit(min($limit, $room))->get() : collect();
            if ($rows->isEmpty()) {
                if ($room <= 0 && (clone $due)->exists()) {
                    $this->state->put(self::CAPPED, $now->toIso8601String());
                } elseif (! DB::table('outgoing_mail')->where('status', 'pending')->exists()) {
                    Cache::forget(self::MARKER);
                }

                return $result;
            }
            foreach ($rows as $row) {
                $outcome = $this->deliver($row);
                $result[$outcome]++;
                if ($outcome !== 'sent' && $this->state->get(self::SUSPENDED) !== null) {
                    break;
                }
            }
            if (count($rows) >= $room) {
                $this->state->put(self::CAPPED, now('UTC')->toIso8601String());
            }
            // The pass that empties the queue clears the marker, so the next ones cost nothing.
            if (! DB::table('outgoing_mail')->where('status', 'pending')->exists()) {
                Cache::forget(self::MARKER);
            }

            return $result;
        } finally {
            $lock->release();
        }
    }

    /** Lets the queue send again after the administrator changed the settings or a test message left. */
    public function resume(): void
    {
        if ($this->state->get(self::SUSPENDED) === null) {
            return;
        }
        $this->state->forget(self::SUSPENDED);
        Cache::forever(self::MARKER, true);
    }

    /**
     * Deletes sent messages after 7 days and failed ones after 30, and restores the marker when a message waits
     * without it (a cleared cache). Hourly.
     *
     * @return array{deleted: int, pending: bool}
     */
    public function prune(int $limit): array
    {
        $now = now('UTC');
        $deleted = 0;
        foreach ([['sent', 'sent_at', 7], ['failed', 'updated_at', 30]] as [$status, $column, $days]) {
            do {
                $ids = DB::table('outgoing_mail')->where('status', $status)->where($column, '<', $now->copy()->subDays($days))->orderBy('id')->limit($limit)->pluck('id');
                $deleted += $ids->isEmpty() ? 0 : DB::table('outgoing_mail')->whereIn('id', $ids)->delete();
            } while ($ids->count() === $limit);
        }
        $pending = DB::table('outgoing_mail')->where('status', 'pending')->exists();
        if ($pending) {
            Cache::forever(self::MARKER, true);
        }

        return ['deleted' => $deleted, 'pending' => $pending];
    }

    /**
     * For the health page.
     *
     * @return array{pending: int, sent_24h: int, failed: int, capped: bool, suspended: ?array{category: string, at: string}, hourly_cap: int}
     */
    public function status(): array
    {
        $now = now('UTC');
        $state = $this->state->many([self::SUSPENDED, self::CAPPED]);
        $capped = $state[self::CAPPED] ?? null;
        $cap = $this->settings->hourlyCap();
        // The flag of the last pass, still true now: a raised cap lifts it without waiting for the next pass.
        $capped = is_string($capped) && $now->copy()->subHour()->lessThan($capped)
            && DB::table('outgoing_mail')->where('sent_at', '>', $now->copy()->subHour())->count() >= $cap;

        return [
            'pending' => DB::table('outgoing_mail')->where('status', 'pending')->count(),
            'sent_24h' => DB::table('outgoing_mail')->where('sent_at', '>', $now->copy()->subDay())->count(),
            'failed' => DB::table('outgoing_mail')->where('status', 'failed')->count(),
            'capped' => $capped,
            'suspended' => $state[self::SUSPENDED] ?? null,
            'hourly_cap' => $cap,
        ];
    }

    /** @return 'sent'|'failed'|'retried' */
    private function deliver(object $row): string
    {
        $class = $this->types->resolve($row->type);
        try {
            if ($class === null) {
                throw new MailNotSent('unavailable');
            }
            $this->mailer->send($row->recipient, $class::fromPayload(json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR)));
        } catch (MailNotSent $failure) {
            return $this->failed($row, $failure->category);
        } catch (Throwable $exception) {
            // A type that cannot rebuild its message will not do better later.
            Log::warning("Queued mail {$row->id} ({$row->type}) could not be built: ".class_basename($exception).': '.InstanceMailer::scrub($exception->getMessage()));

            return $this->failed($row, 'invalid');
        }
        DB::table('outgoing_mail')->where('id', $row->id)->update(['status' => 'sent', 'attempts' => $row->attempts + 1, 'sent_at' => now('UTC'), 'next_attempt_at' => null, 'updated_at' => now('UTC')]);

        return 'sent';
    }

    /** @return 'failed'|'retried' */
    private function failed(object $row, string $category): string
    {
        if (in_array($category, self::STOPPING, true)) {
            DB::table('outgoing_mail')->where('id', $row->id)->update(['last_error' => $category, 'updated_at' => now('UTC')]);
            $this->state->put(self::SUSPENDED, ['category' => $category, 'at' => now('UTC')->toIso8601String()]);

            return 'retried';
        }
        $attempts = $row->attempts + 1;
        $final = in_array($category, ['unavailable', 'invalid'], true) || $attempts > count(self::RETRY_MINUTES);
        DB::table('outgoing_mail')->where('id', $row->id)->update([
            'status' => $final ? 'failed' : 'pending', 'attempts' => $attempts, 'last_error' => $category,
            'next_attempt_at' => $final ? null : now('UTC')->addMinutes(self::RETRY_MINUTES[$attempts - 1]),
            'updated_at' => now('UTC'),
        ]);

        return $final ? 'failed' : 'retried';
    }
}
