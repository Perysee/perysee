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

namespace App\Licensing;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * A license signed by the Perysee API. The API sends the exact string it signed, so the signature is checked over
 * those bytes before anything in them is read. The public keys are trusted by id (resources/license-keys.json), so
 * a key can be replaced without breaking the licenses already issued.
 */
final readonly class LicenseDocument
{
    /**
     * @param  list<string>  $entitlements
     */
    private function __construct(
        public int $installationId,
        public string $instanceId,
        public string $plan,
        public array $entitlements,
        public ?int $maxSites,
        public bool $overLimit,
        public CarbonImmutable $issuedAt,
        public CarbonImmutable $validUntil,
        public ?int $sites = null,
        public ?CarbonImmutable $overLimitUntil = null,
    ) {}

    /**
     * @param  array<string, string>  $keys  key id => base64 of the 32-byte public key
     */
    public static function verify(mixed $signed, array $keys): self
    {
        if (! function_exists('sodium_crypto_sign_verify_detached')) {
            throw new LicenseException('The PHP sodium extension is required to check the license.');
        }
        $document = is_array($signed) ? ($signed['document'] ?? null) : null;
        $signature = is_array($signed) ? ($signed['signature'] ?? null) : null;
        $keyId = is_array($signed) ? ($signed['keyId'] ?? null) : null;
        if (! is_string($document) || ! is_string($signature) || ! is_string($keyId)) {
            throw new LicenseException('The license sent by Perysee is incomplete.');
        }
        $key = base64_decode($keys[$keyId] ?? '', true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new LicenseException("The license is signed with the unknown key \"{$keyId}\". Update Perysee to trust it.");
        }
        $bytes = base64_decode($signature, true);
        if ($bytes === false || strlen($bytes) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($bytes, $document, $key)) {
            throw new LicenseException('The license signature is not valid. It was not used.');
        }

        return self::read(json_decode($document, true));
    }

    /**
     * The trusted public keys, from a JSON file shaped like {"keys": {"id": "base64"}}.
     *
     * @return array<string, string>
     */
    public static function keysFromFile(string $path): array
    {
        $json = is_file($path) ? file_get_contents($path) : false;
        $data = $json === false ? null : json_decode($json, true);
        $keys = [];
        foreach (is_array($data['keys'] ?? null) ? $data['keys'] : [] as $id => $key) {
            if (is_string($id) && is_string($key)) {
                $keys[$id] = $key;
            }
        }

        return $keys;
    }

    private static function read(mixed $data): self
    {
        if (! is_array($data) || ($data['v'] ?? null) !== 1) {
            throw new LicenseException('This license format is not supported. Update Perysee.');
        }
        $entitlements = $data['entitlements'] ?? null;
        $valid = is_int($data['installationId'] ?? null) && is_string($data['instanceId'] ?? null) && is_string($data['plan'] ?? null)
            && is_array($entitlements) && array_is_list($entitlements) && array_filter($entitlements, 'is_string') === $entitlements
            && (($data['maxSites'] ?? null) === null || is_int($data['maxSites'])) && is_bool($data['overLimit'] ?? null)
            && is_string($data['issuedAt'] ?? null) && is_string($data['validUntil'] ?? null)
            // Sent by newer APIs only: the sites the account tracks, and when an over-limit warning ends.
            && (($data['sites'] ?? null) === null || is_int($data['sites']))
            && (($data['overLimitUntil'] ?? null) === null || is_string($data['overLimitUntil']));
        if (! $valid) {
            throw new LicenseException('The license sent by Perysee cannot be read.');
        }
        try {
            $issuedAt = CarbonImmutable::parse($data['issuedAt'])->utc();
            $validUntil = CarbonImmutable::parse($data['validUntil'])->utc();
            $overLimitUntil = is_string($data['overLimitUntil'] ?? null) ? CarbonImmutable::parse($data['overLimitUntil'])->utc() : null;
        } catch (Throwable) {
            throw new LicenseException('The license sent by Perysee cannot be read.');
        }

        return new self($data['installationId'], $data['instanceId'], $data['plan'], $entitlements, $data['maxSites'] ?? null, $data['overLimit'], $issuedAt, $validUntil, $data['sites'] ?? null, $overLimitUntil);
    }
}
