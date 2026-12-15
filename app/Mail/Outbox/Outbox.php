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

use App\Modules\ModuleApi;
use App\Modules\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Queues an e-mail instead of sending it now (ADR 016). The tick sends the queue a few messages a minute, under the
 * hourly cap of the mail settings, retries what the server refused for a passing reason and stops the whole queue
 * when the settings themselves are wrong. Use it for every message that is not an answer to the person who asked
 * (alerts, reports); invitations and the test message stay immediate.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::MAIL_QUEUE_SINCE}.
 */
final class Outbox
{
    /** The largest JSON data a message may carry. */
    public const MAX_PAYLOAD_BYTES = 65535;

    public function __construct(private readonly MailTypes $types) {}

    /**
     * Queues a message of a declared type. With an idempotency key, a message already queued with the same key
     * (sent or not, until it is purged) wins and false is returned.
     *
     * @param  array<string, mixed>  $payload  JSON data for {@see QueuedMail::fromPayload()}; never a secret.
     *
     * @throws InvalidArgumentException for an invalid address, an undeclared type or data too large.
     */
    public function queue(string $module, string $to, string $type, array $payload, ?string $key = null): bool
    {
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false || strlen($to) > 254) {
            throw new InvalidArgumentException('The recipient must be an e-mail address.');
        }
        if ($this->types->resolve($type) === null) {
            throw new InvalidArgumentException("Mail type \"{$type}\" is not declared.");
        }
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($json) > self::MAX_PAYLOAD_BYTES) {
            throw new InvalidArgumentException('The data of a queued message is limited to 64 KiB.');
        }
        if ($key !== null && ($key === '' || strlen($key) > 191)) {
            throw new InvalidArgumentException('An idempotency key has 1 to 191 characters.');
        }
        $now = now('UTC');
        $row = ['recipient' => $to, 'type' => $type, 'payload' => $json, 'module' => mb_substr($module, 0, 40), 'status' => 'pending', 'next_attempt_at' => $now, 'idempotency_key' => $key, 'created_at' => $now, 'updated_at' => $now];
        $queued = $key === null ? DB::table('outgoing_mail')->insert($row) : DB::table('outgoing_mail')->insertOrIgnore($row) === 1;
        if ($queued) {
            Cache::forever(OutboxDelivery::MARKER, true);
        }

        return $queued;
    }

    /** Queues a plain-text notification, as the "core.mail" channel sends it. */
    public function queueNotification(string $module, string $to, Notification $notification, ?string $key = null): bool
    {
        return $this->queue($module, $to, 'core.notification', ['subject' => $notification->subject, 'body' => $notification->body, 'level' => $notification->level, 'url' => $notification->url], $key);
    }
}
