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

use App\Models\Website;
use Illuminate\Http\Request;

class Dimensions
{
    /**
     * Characters each UTM part may take once written in JSON (a quote takes two): the three of them and their frame
     * then fit the 512 characters of the campaign columns.
     */
    private const CAMPAIGN_PART = 150;

    /**
     * The campaign of an event as it is counted, or null without any UTM part. Parts are bounded here too, for the
     * events stored before they were bounded at collection.
     */
    public static function campaign(?string $source, ?string $medium, ?string $campaign): ?string
    {
        if (! $source && ! $medium && ! $campaign) {
            return null;
        }

        return json_encode(['source' => self::bounded($source), 'medium' => self::bounded($medium), 'campaign' => self::bounded($campaign)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function bounded(?string $value): ?string
    {
        while ($value !== null && ($excess = mb_strlen(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) - 2 - self::CAMPAIGN_PART) > 0) {
            // A character takes at most six in JSON: never cut more than needed.
            $value = mb_substr($value, 0, mb_strlen($value) - (int) ceil($excess / 6));
        }

        return $value;
    }

    public function values(array $data, Request $request, ?Website $site = null): array
    {
        $host = null;
        if (! empty($data['ref'])) {
            $parsed = parse_url($data['ref']);
            if (is_array($parsed) && in_array($parsed['scheme'] ?? '', ['http', 'https'], true) && ! isset($parsed['user']) && ! isset($parsed['pass'])) {
                $candidate = strtolower($parsed['host'] ?? '');
                if (strlen($candidate) <= 253 && filter_var($candidate, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                    $host = $candidate;
                }
            }
        }
        $status = empty($data['ref']) ? 'absent' : ($host ? 'valid' : 'invalid');
        if ($host && in_array($host, $site?->allowed_domains ?? [], true)) {
            $host = null;
            $status = 'internal';
        }
        $agent = strtolower($request->userAgent() ?? '');
        $client = app(Device::class)->details($agent, $data['device_hint'] ?? null);

        return [
            'source_value' => app(Sources::class)->resolve($this->text($data['utm_source'] ?? null), $host, $status), 'referrer_status' => $status,
            'event_name' => $data['event_name'] ?? null, 'referrer_host' => $host,
            'utm_source' => $this->text($data['utm_source'] ?? null), 'utm_medium' => $this->text($data['utm_medium'] ?? null),
            'utm_campaign' => $this->text($data['utm_campaign'] ?? null), ...$client,
            'dimensions_available' => count(array_intersect(array_keys($data), ['ref', 'utm_source', 'utm_medium', 'utm_campaign'])) > 0, 'tracking_mode' => $data['mode'],
        ];
    }

    private function text(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        if (preg_match('/[\x00-\x1f\x7f@\\\\\/?#=&]|[a-f0-9]{32,}/i', $value)) {
            return ':redacted';
        }

        return self::bounded($value);
    }
}
