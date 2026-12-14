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

namespace App\Modules\Catalog;

use App\Modules\Manifest;

/**
 * One module offered by the Perysee catalog. The fields listed in {@see self::SIGNED} are covered by the
 * Ed25519 signature; the name and the description are display text and are not.
 *
 * Signature version 1 covers the archive and its compatibility. Version 2 also covers the plan the module needs and
 * the entitlement a license must list for it, and says it is version 2 so its bytes never read as version 1. A paid
 * module is only downloadable in version 2: otherwise a catalog could present it as free.
 */
final readonly class CatalogEntry
{
    /** Signed fields per signature version, in the order of the canonical payload (sorted by name). */
    public const SIGNED = [
        1 => ['api', 'core', 'downloadUrl', 'sha256', 'slug', 'stability', 'tier', 'version'],
        2 => ['api', 'core', 'downloadUrl', 'entitlement', 'requiredPlan', 'sha256', 'sig', 'slug', 'stability', 'tier', 'version'],
    ];

    /** The pattern of an entitlement, as in a manifest and in the API. */
    public const ENTITLEMENT = '/^[a-z0-9][a-z0-9._-]{0,79}$/D';

    public function __construct(
        public string $slug,
        public string $name,
        public string $description,
        public string $version,
        public string $requiredPlan,
        public string $stability,
        public string $tier,
        public int $api,
        public string $core,
        public ?string $downloadUrl,
        public ?string $sha256,
        public ?string $signature,
        public ?string $keyId,
        public string $entitlement,
        public int $signatureVersion = 1,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $text = static fn (string $field, string $pattern): string => is_string($data[$field] ?? null) && preg_match($pattern, $data[$field]) === 1
            ? $data[$field]
            : throw new CatalogException("The catalog entry has an invalid \"{$field}\".");
        $optional = static fn (string $field, string $pattern): ?string => ($data[$field] ?? null) === null
            ? null
            : (is_string($data[$field]) && preg_match($pattern, $data[$field]) === 1 ? $data[$field] : throw new CatalogException("The catalog entry has an invalid \"{$field}\"."));
        if (! is_int($data['api'] ?? null) || $data['api'] < 1) {
            throw new CatalogException('The catalog entry has an invalid "api".');
        }
        $version = '/^\d+\.\d+\.\d+(?:-[a-zA-Z0-9.-]+)?$/D';
        $signatureVersion = $data['signatureVersion'] ?? 1;
        if (! in_array($signatureVersion, array_keys(self::SIGNED), true)) {
            throw new CatalogException('The catalog entry has an invalid "signatureVersion".');
        }
        $slug = $text('slug', '/^[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])?$/D');

        return new self(
            slug: $slug,
            name: is_string($data['name'] ?? null) ? mb_substr(trim($data['name']), 0, 100) : '',
            description: is_string($data['description'] ?? null) ? mb_substr(trim($data['description']), 0, 300) : '',
            version: $text('version', $version),
            requiredPlan: $text('requiredPlan', '/^(free|pro|agency)$/D'),
            stability: $text('stability', '/^('.implode('|', Manifest::STABILITY_LEVELS).')$/D'),
            tier: $text('tier', '/^official$/D'),
            api: $data['api'],
            core: $text('core', $version),
            downloadUrl: $optional('downloadUrl', '#^https://[A-Za-z0-9.-]+(?::\d+)?/[A-Za-z0-9._~/%+-]+$#D'),
            sha256: $optional('sha256', '/^[0-9a-f]{64}$/D'),
            signature: $optional('signature', '/^[A-Za-z0-9+\/]+={0,2}$/D'),
            keyId: $optional('keyId', '/^[A-Za-z0-9._-]{1,40}$/D'),
            entitlement: $optional('entitlement', self::ENTITLEMENT) ?? $slug,
            signatureVersion: $signatureVersion,
        );
    }

    /**
     * What the maintainer signs: the signed fields of a version as compact JSON, keys sorted by name.
     * scripts/sign-module.mjs in the API produces the same bytes.
     *
     * @param  array<string, mixed>  $data
     */
    public static function canonicalPayload(array $data, int $version = 1): string
    {
        $data['sig'] = $version;
        $payload = [];
        foreach (self::SIGNED[$version] ?? throw new CatalogException("Unknown signature version {$version}.") as $field) {
            $payload[$field] = $data[$field] ?? null;
        }

        return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function isPaid(): bool
    {
        return $this->requiredPlan !== 'free';
    }

    /**
     * Whether the entry carries everything needed to download and verify it. A paid module also needs a version 2
     * signature, which covers its plan and its entitlement.
     */
    public function isDownloadable(): bool
    {
        return ($this->isPaid() ? $this->signatureVersion === 2 : true)
            && $this->downloadUrl !== null
            && $this->sha256 !== null
            && $this->signature !== null
            && $this->keyId !== null;
    }

    public function payload(): string
    {
        return self::canonicalPayload([
            'api' => $this->api, 'core' => $this->core, 'downloadUrl' => $this->downloadUrl, 'sha256' => $this->sha256,
            'slug' => $this->slug, 'stability' => $this->stability, 'tier' => $this->tier, 'version' => $this->version,
            'requiredPlan' => $this->requiredPlan, 'entitlement' => $this->entitlement,
        ], $this->signatureVersion);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug, 'name' => $this->name, 'description' => $this->description, 'version' => $this->version,
            'requiredPlan' => $this->requiredPlan, 'stability' => $this->stability, 'tier' => $this->tier, 'api' => $this->api,
            'core' => $this->core, 'downloadUrl' => $this->downloadUrl, 'sha256' => $this->sha256,
            'signature' => $this->signature, 'keyId' => $this->keyId, 'entitlement' => $this->entitlement,
            'signatureVersion' => $this->signatureVersion,
        ];
    }
}
