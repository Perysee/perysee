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

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Talks to the licensing routes of the Perysee API. It is only called after an administrator pasted an activation
 * key: an instance that never activates a license never contacts it. It sends the instance identifier, its address,
 * its version and how many sites it tracks, since plans are sold by number of sites: a number only, never the names,
 * addresses or audience of the sites.
 */
final class LicenseClient
{
    public const MAX_BYTES = 64 * 1024;

    /**
     * @return array{token: string, license: mixed}
     */
    public function activate(string $key, string $instanceId, string $url, int $sites): array
    {
        $data = $this->read(fn (PendingRequest $request) => $request->post($this->url('activate'), [
            'activationKey' => $key, 'instanceId' => $instanceId, 'url' => $url, 'coreVersion' => (string) config('perysee.version'),
            'sites' => $sites,
        ]));
        if (! is_string($data['token'] ?? null) || $data['token'] === '') {
            throw new LicenseException('Perysee did not send an installation token.');
        }

        return ['token' => $data['token'], 'license' => $data['license'] ?? null];
    }

    public function license(string $token, int $sites): mixed
    {
        return $this->read(fn (PendingRequest $request) => $request->withToken($token)->get($this->url('license'), ['sites' => $sites]))['license'] ?? null;
    }

    public function deactivate(string $token): void
    {
        $this->read(fn (PendingRequest $request) => $request->withToken($token)->post($this->url('deactivate')), allowEmpty: true);
    }

    private function url(string $route): string
    {
        $base = rtrim((string) config('perysee.licensing.api_url'), '/');
        $host = parse_url($base, PHP_URL_HOST);
        $local = in_array($host, ['127.0.0.1', 'localhost'], true);
        if (! str_starts_with($base, 'https://') && ! ($local && str_starts_with($base, 'http://'))) {
            throw new LicenseException('The licensing address must use HTTPS.');
        }

        return "{$base}/api/v1/installation/{$route}";
    }

    /**
     * @param  callable(PendingRequest): Response  $send
     * @return array<string, mixed>
     */
    private function read(callable $send, bool $allowEmpty = false): array
    {
        $request = Http::withHeaders(['Accept' => 'application/json', 'User-Agent' => 'Perysee/'.config('perysee.version')])
            ->timeout(10)->connectTimeout(5)->withoutRedirecting();
        try {
            $response = $send($request);
        } catch (LicenseException $exception) {
            throw $exception;
        } catch (ConnectionException) {
            throw new LicenseException('The Perysee licensing service cannot be reached from this server.');
        } catch (Throwable $exception) {
            throw new LicenseException('The Perysee licensing service could not be reached: '.$exception->getMessage());
        }
        if ($response->status() === 401) {
            throw new LicenseException('This installation was revoked from the Perysee account.', revoked: true);
        }
        $body = $response->body();
        if (strlen($body) > self::MAX_BYTES) {
            throw new LicenseException('The Perysee licensing answer is too large.');
        }
        $data = json_decode($body, true);
        if (! $response->successful()) {
            $message = is_array($data) && is_string($data['message'] ?? null) ? mb_substr($data['message'], 0, 300) : null;
            throw new LicenseException($message ?? 'The Perysee licensing service answered with HTTP '.$response->status().'.');
        }
        if ($body === '' && $allowEmpty) {
            return [];
        }
        if (! is_array($data)) {
            throw new LicenseException('The Perysee licensing answer cannot be read.');
        }

        return $data;
    }
}
