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

namespace App\Analytics\Ingestion;

use Symfony\Component\HttpFoundation\Response;

/**
 * The headers every answer of /api/collect carries, refusals included: the tracker runs on another origin and must
 * be able to read the status and Retry-After to back off (ADR 015). Applied by the controller to its own answers and
 * by the exception handler (bootstrap/app.php) to the rendered refusals.
 */
final class CollectorHeaders
{
    /** Seconds a client waits after a 503 before it sends again. */
    public const UNAVAILABLE_RETRY_SECONDS = 60;

    public static function apply(Response $response): Response
    {
        $headers = $response->headers;
        $headers->set('Access-Control-Allow-Origin', '*');
        $exposed = array_filter(array_map('trim', explode(',', (string) $headers->get('Access-Control-Expose-Headers'))));
        $headers->set('Access-Control-Expose-Headers', implode(', ', array_unique([...$exposed, 'Retry-After'])));
        if (! $headers->has('Vary')) {
            $headers->set('Vary', 'Origin');
        }
        $retry = match ($response->getStatusCode()) {
            429 => (int) config('perysee.collect.rate_limit.decay_seconds'),
            503 => self::UNAVAILABLE_RETRY_SECONDS,
            default => null,
        };
        if ($retry !== null && ! $headers->has('Retry-After')) {
            $headers->set('Retry-After', (string) max(1, $retry));
        }

        return $response;
    }
}
