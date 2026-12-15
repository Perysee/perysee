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

namespace App\Support\Outbound;

use App\Modules\ModuleApi;
use RuntimeException;

/**
 * A call through {@see OutboundHttp} failed: no answer in time (status null) or an answer that is not 2xx. The
 * message holds the status only, never the address nor the body of the answer.
 *
 * `hint` (since {@see ModuleApi::ASSISTANT_API_SINCE}) is a short excerpt of the error the service gave (its
 * `error.message`, `error.code` or `error` field), lower case, at most 200 characters, with every run of 20 or more
 * letters, digits, - or _ replaced by `***` so that no key or token can survive. It is for a diagnosis on screen
 * ("this model does not support tools"); it is never part of the message, so a log never holds it.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::OUTBOUND_SINCE}.
 */
final class OutboundFailed extends RuntimeException
{
    public function __construct(public readonly ?int $status, public readonly ?string $hint = null)
    {
        parent::__construct($status === null ? 'The service did not answer in time.' : "The service answered with status {$status}.");
    }

    /** The hint of an error body, as described above; null when the body names no error. */
    public static function hintOf(string $body): ?string
    {
        $data = json_decode($body, true);
        $error = is_array($data) ? ($data['error'] ?? $data['message'] ?? null) : null;
        if (is_array($error)) {
            $error = implode(' ', array_filter([$error['code'] ?? null, $error['type'] ?? null, $error['message'] ?? null], 'is_string'));
        }
        if (! is_string($error) || trim($error) === '') {
            return null;
        }
        $masked = (string) preg_replace('/[A-Za-z0-9_\-]{20,}/', '***', mb_strtolower($error));

        return mb_substr((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $masked), 0, 200);
    }
}
