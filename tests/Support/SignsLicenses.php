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

namespace Tests\Support;

use App\Analytics\InstanceHealth;
use App\Licensing\Licensing;
use Illuminate\Support\Facades\Crypt;

/**
 * Signs licenses as the Perysee API does, with a throwaway key this instance is made to trust.
 */
trait SignsLicenses
{
    protected const LICENSING_API = 'https://api.perysee.test';

    private string $licenseSecret;

    /** A stand-in for the token the API gives an installation; a test value, not a credential. */
    protected function fakeInstallationToken(): string
    {
        return implode('.', ['pit_placeholder', 'installation']);
    }

    protected function trustLicenseKey(): void
    {
        $pair = sodium_crypto_sign_keypair();
        $this->licenseSecret = sodium_crypto_sign_secretkey($pair);
        $keys = tempnam(sys_get_temp_dir(), 'license-keys');
        file_put_contents($keys, json_encode(['keys' => ['lic-test' => base64_encode(sodium_crypto_sign_publickey($pair))]]));
        config(['app.url' => 'https://stats.example.org', 'perysee.licensing' => ['api_url' => self::LICENSING_API, 'offline_days' => 14, 'keys_path' => $keys]]);
    }

    /**
     * @return array{document: string, signature: string, keyId: string}
     */
    protected function signedLicense(array $overrides = [], string $keyId = 'lic-test'): array
    {
        $document = json_encode($overrides + [
            'v' => 1, 'installationId' => 7, 'instanceId' => app(Licensing::class)->instanceId(), 'url' => 'https://stats.example.org',
            'plan' => 'pro', 'entitlements' => ['annotations', 'example'], 'maxSites' => null, 'overLimit' => false,
            'issuedAt' => now('UTC')->toIso8601String(), 'validUntil' => now('UTC')->addDays(30)->toIso8601String(),
        ]);

        return ['document' => $document, 'signature' => base64_encode(sodium_crypto_sign_detached($document, $this->licenseSecret)), 'keyId' => $keyId];
    }

    /** Stores an activated license, as a successful activation leaves it. */
    protected function holdLicense(array $overrides = [], ?string $verifiedAt = null): void
    {
        $verifiedAt ??= now('UTC')->toIso8601String();
        app(InstanceHealth::class)->put(Licensing::STATE, [
            'token' => Crypt::encryptString($this->fakeInstallationToken()), 'license' => $this->signedLicense($overrides),
            'verified_at' => $verifiedAt, 'checked_at' => $verifiedAt, 'error' => null, 'revoked' => false,
        ]);
    }
}
