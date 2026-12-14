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

/**
 * The built tracker in public/tracker and its fingerprint. scripts/build-tracker.mjs writes the fingerprint (the first
 * 12 hex digits of the SHA-256 of lueur.v1.js) to lueur.v1.json; without that file it is computed here. Pages of the
 * Core load /lueur.js?v=<fingerprint>, cached for a year; the snippet of the sites keeps /lueur.js, cached for an hour,
 * so that a new version reaches the visited sites without any change on their side (ADR 015).
 */
class TrackerAsset
{
    private ?string $fingerprint = null;

    private bool $read = false;

    public function __construct(private ?string $directory = null) {}

    public function path(bool $gzip = false): string
    {
        return ($this->directory ?? public_path('tracker')).'/lueur.v1.js'.($gzip ? '.gz' : '');
    }

    /** Null when the script is not built. */
    public function fingerprint(): ?string
    {
        if (! $this->read) {
            $this->read = true;
            $script = $this->path();
            if (is_file($script)) {
                $built = json_decode((string) @file_get_contents(substr($script, 0, -3).'.json'), true);
                $this->fingerprint = is_array($built) && is_string($built['hash'] ?? null) && preg_match('/^[a-f0-9]{12}$/D', $built['hash'])
                    ? $built['hash']
                    : substr((string) hash_file('sha256', $script), 0, 12);
            }
        }

        return $this->fingerprint;
    }

    /** The address of the script for a page of the Core: fingerprinted when the script is built. */
    public function versionedUrl(): string
    {
        $fingerprint = $this->fingerprint();

        return route('tracker.script', $fingerprint === null ? [] : ['v' => $fingerprint]);
    }
}
