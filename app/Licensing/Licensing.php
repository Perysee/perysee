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

use App\Analytics\InstanceHealth;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

/**
 * The license of this instance. An administrator activates it once with a key created in their Perysee account; the
 * instance then refreshes it daily. The state lives in `analytics_state` (no migration), the installation token
 * encrypted with the application key.
 *
 * A license counts while it is within its signed validity and was confirmed by Perysee within the offline period
 * (`perysee.licensing.offline_days`): an outage of the licensing service never cuts anyone off at once. When it
 * lapses, paid modules stop; data and collection are never touched.
 */
class Licensing
{
    public const STATE = 'license';

    public const INSTANCE_ID = 'instance_id';

    private ?LicenseDocument $document = null;

    private ?string $documentSource = null;

    public function __construct(private InstanceHealth $state, private LicenseClient $client) {}

    /** A random identifier of this instance, created once. It names the instance to Perysee and nothing else. */
    public function instanceId(): string
    {
        $id = $this->state->get(self::INSTANCE_ID);
        if (is_string($id) && Str::isUuid($id)) {
            return $id;
        }
        $id = (string) Str::uuid();
        $this->state->put(self::INSTANCE_ID, $id);

        return $id;
    }

    public function activate(string $key): void
    {
        $saved = $this->saved();
        if (($saved['token'] ?? null) !== null) {
            throw new LicenseException('A license is already active. Deactivate it first.');
        }
        $sites = $this->trackedSites();
        $answer = $this->client->activate(trim($key), $this->instanceId(), (string) config('app.url'), $sites);
        try {
            $this->check($answer['license']);
        } catch (LicenseException $exception) {
            // The key is spent: free the place in the account rather than leave an installation nobody can use.
            rescue(fn () => $this->client->deactivate($answer['token']), report: false);
            throw $exception;
        }
        $now = now('UTC')->toIso8601String();
        $this->state->put(self::STATE, [
            'token' => Crypt::encryptString($answer['token']),
            'license' => $answer['license'],
            'verified_at' => $now,
            'checked_at' => $now,
            'error' => null,
            'revoked' => false,
            'reported_sites' => $sites,
        ]);
    }

    /** Asks Perysee for the current license. A failure keeps the last one and records why. */
    public function refresh(): array
    {
        $saved = $this->saved();
        $token = $this->token($saved);
        if ($token === null) {
            return $this->status();
        }
        $now = now('UTC')->toIso8601String();
        try {
            $sites = $this->trackedSites();
            $license = $this->client->license($token, $sites);
            $this->check($license);
            $this->state->put(self::STATE, ['license' => $license, 'verified_at' => $now, 'checked_at' => $now, 'error' => null, 'reported_sites' => $sites] + $saved);
        } catch (LicenseException $exception) {
            $this->state->put(self::STATE, $exception->revoked
                ? ['token' => null, 'license' => null, 'verified_at' => null, 'checked_at' => $now, 'error' => $exception->getMessage(), 'revoked' => true]
                : ['checked_at' => $now, 'error' => $exception->getMessage()] + $saved);
        }

        return $this->status();
    }

    /**
     * How many sites this instance tracks, as plans count them: demo sites and sites being deleted left out. Only this
     * number is sent to Perysee.
     */
    public function trackedSites(): int
    {
        return DB::table('websites')->where('is_demo', false)->whereNull('deleting_at')->count();
    }

    /**
     * Called when a site is added or removed: checks the license again once the response is sent, so Perysee counts
     * the sites at once rather than at the next daily check. Returns a warning when the account now tracks more sites
     * than its plan covers, estimated from the last confirmed total and the change on this instance.
     */
    public function sitesChanged(): ?string
    {
        $saved = $this->saved();
        if ($this->token($saved) === null) {
            return null;
        }
        defer(fn () => $this->refresh());

        $document = $this->document($saved['license'] ?? null);
        if ($document === null || $document->plan === 'free' || $document->sites === null || $document->maxSites === null) {
            return null;
        }
        $local = $this->trackedSites();
        $reported = is_int($saved['reported_sites'] ?? null) ? $saved['reported_sites'] : $local;
        $sites = $document->sites - $reported + $local;
        if ($sites <= $document->maxSites) {
            return null;
        }

        // A grace period already running keeps its end; otherwise Perysee starts one when it counts this site.
        $until = $document->overLimit && $document->overLimitUntil !== null ? $document->overLimitUntil : CarbonImmutable::now('UTC')->addDays(14);

        return __('Your Perysee account now tracks about :sites sites and your plan covers :covered. Everything keeps working until :until: choose a plan with more sites in your Perysee account, or remove sites.', ['sites' => $sites, 'covered' => $document->maxSites, 'until' => $until->toDateString()]);
    }

    /** Releases the license so its place can serve another instance. */
    public function deactivate(): void
    {
        $token = $this->token($this->saved());
        if ($token !== null) {
            try {
                $this->client->deactivate($token);
            } catch (LicenseException $exception) {
                if (! $exception->revoked) {
                    throw $exception;
                }
            }
        }
        $this->state->forget(self::STATE);
    }

    /** Whether the license currently grants this entitlement (from a module's module.json). */
    public function grants(string $entitlement): bool
    {
        $status = $this->status();

        return $status['state'] === 'valid' && in_array($entitlement, $status['entitlements'], true);
    }

    /**
     * The Authorization header value for a request to $url, or null. The installation token only ever goes to the
     * licensing API itself (same scheme, host and port), never to any other address.
     */
    public function authorizationFor(string $url): ?string
    {
        $token = $this->token($this->saved());
        if ($token === null) {
            return null;
        }
        $origin = static fn (string $address): ?string => ($parts = parse_url($address)) && isset($parts['scheme'], $parts['host'])
            ? strtolower($parts['scheme'].'://'.$parts['host'].':'.($parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80)))
            : null;
        $api = $origin((string) config('perysee.licensing.api_url'));

        return $api !== null && $origin($url) === $api ? 'Bearer '.$token : null;
    }

    /**
     * What the administration shows. Never contains the token.
     *
     * @return array{state: string, plan: ?string, entitlements: list<string>, max_sites: ?int, sites: ?int, over_limit: bool, over_limit_until: ?string, over_limit_state: ?string, valid_until: ?string, verified_at: ?string, offline_until: ?string, checked_at: ?string, error: ?string, instance_id: string}
     */
    public function status(): array
    {
        $saved = $this->saved();
        $status = [
            'state' => ($saved['revoked'] ?? false) === true ? 'revoked' : 'none', 'plan' => null, 'entitlements' => [], 'max_sites' => null,
            'sites' => null, 'over_limit' => false, 'over_limit_until' => null, 'over_limit_state' => null, 'valid_until' => null, 'verified_at' => null, 'offline_until' => null,
            'checked_at' => $saved['checked_at'] ?? null, 'error' => $saved['error'] ?? null, 'instance_id' => $this->instanceId(),
        ];
        $document = $this->document($saved['license'] ?? null);
        $verifiedAt = is_string($saved['verified_at'] ?? null) ? CarbonImmutable::parse($saved['verified_at'])->utc() : null;
        if ($document === null || $verifiedAt === null || $this->token($saved) === null) {
            return $status;
        }
        $offlineUntil = $verifiedAt->addDays((int) config('perysee.licensing.offline_days', 14));
        $now = CarbonImmutable::now('UTC');

        return [
            'state' => $now->lessThanOrEqualTo($document->validUntil) && $now->lessThanOrEqualTo($offlineUntil) ? 'valid' : 'expired',
            'plan' => $document->plan, 'entitlements' => $document->entitlements, 'max_sites' => $document->maxSites,
            'sites' => $document->sites, 'over_limit' => $document->overLimit,
            'over_limit_until' => $document->overLimitUntil?->toIso8601String(), 'over_limit_state' => $this->overLimitState($document, $now),
            'valid_until' => $document->validUntil->toIso8601String(),
            'verified_at' => $verifiedAt->toIso8601String(), 'offline_until' => $offlineUntil->toIso8601String(),
        ] + $status;
    }

    /**
     * Over the sites of the plan, the account first gets a grace period (paid modules still load until overLimitUntil);
     * after it, this instance is cut and runs the free features only. Null when the account is within its plan.
     */
    private function overLimitState(LicenseDocument $document, CarbonImmutable $now): ?string
    {
        if (! $document->overLimit) {
            return null;
        }

        return $document->overLimitUntil !== null && $document->overLimitUntil->greaterThan($now) ? 'grace' : 'cut';
    }

    /** Verifies a license for this instance, or throws. */
    private function check(mixed $signed): LicenseDocument
    {
        $document = LicenseDocument::verify($signed, LicenseDocument::keysFromFile((string) config('perysee.licensing.keys_path')));
        if ($document->instanceId !== $this->instanceId()) {
            throw new LicenseException('This license belongs to another Perysee instance.');
        }

        return $document;
    }

    /** The stored license, verified again: a row edited in the database does not grant anything. */
    private function document(mixed $signed): ?LicenseDocument
    {
        $source = json_encode($signed);
        if ($source !== $this->documentSource) {
            $this->documentSource = $source;
            $this->document = $signed === null ? null : rescue(fn () => $this->check($signed), null, report: false);
        }

        return $this->document;
    }

    private function token(array $saved): ?string
    {
        if (! is_string($saved['token'] ?? null)) {
            return null;
        }
        try {
            return Crypt::decryptString($saved['token']);
        } catch (DecryptException) {
            // The application key changed: the token is lost, the administrator activates again.
            return null;
        }
    }

    private function saved(): array
    {
        $saved = $this->state->get(self::STATE, []);

        return is_array($saved) ? $saved : [];
    }
}
