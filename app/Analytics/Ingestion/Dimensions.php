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
    /** The size of the campaign columns, in characters. */
    private const CAMPAIGN = 512;

    /**
     * Characters each UTM part may take once written in JSON (a quote takes two) when the three of them do not fit the
     * column as they are: with their frame, they then do.
     */
    private const CAMPAIGN_PART = 150;

    /**
     * The campaign of an event as it is counted, or null without any UTM part. It is shortened here too, for the
     * events stored before it was shortened at collection.
     */
    public static function campaign(?string $source, ?string $medium, ?string $campaign): ?string
    {
        if (! $source && ! $medium && ! $campaign) {
            return null;
        }

        return self::encode(self::fitted($source, $medium, $campaign));
    }

    /**
     * The three parts as they are when their campaign fits its column, so that what an earlier version could count
     * keeps the same value and the same counters; shortened otherwise.
     *
     * @return array{source: ?string, medium: ?string, campaign: ?string}
     */
    private static function fitted(?string $source, ?string $medium, ?string $campaign): array
    {
        $parts = ['source' => $source, 'medium' => $medium, 'campaign' => $campaign];

        return mb_strlen(self::encode($parts)) <= self::CAMPAIGN ? $parts : array_map(self::bounded(...), $parts);
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function bounded(?string $value): ?string
    {
        while ($value !== null && ($excess = mb_strlen(self::encode($value)) - 2 - self::CAMPAIGN_PART) > 0) {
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

        $utm = self::fitted($this->text($data['utm_source'] ?? null), $this->text($data['utm_medium'] ?? null), $this->text($data['utm_campaign'] ?? null));

        return [
            'source_value' => app(Sources::class)->resolve($this->text($data['utm_source'] ?? null), $host, $status), 'referrer_status' => $status,
            'event_name' => $data['event_name'] ?? null, 'referrer_host' => $host,
            'utm_source' => $utm['source'], 'utm_medium' => $utm['medium'],
            'utm_campaign' => $utm['campaign'], ...$client,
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

        return $value;
    }
}
