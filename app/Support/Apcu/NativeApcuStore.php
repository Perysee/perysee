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

namespace App\Support\Apcu;

/** The APCu extension itself. Every call is guarded: without the extension, nothing is found and nothing is kept. */
final class NativeApcuStore implements ApcuStore
{
    public function available(): bool
    {
        return extension_loaded('apcu') && function_exists('apcu_enabled') && apcu_enabled();
    }

    public function processId(): int
    {
        return (int) getmypid();
    }

    public function fetch(string $key): mixed
    {
        if (! $this->available()) {
            return false;
        }
        $value = apcu_fetch($key, $success);

        return $success ? $value : false;
    }

    public function add(string $key, mixed $value, int $ttl): bool
    {
        return $this->available() && apcu_add($key, $value, $ttl);
    }

    public function store(string $key, mixed $value, int $ttl): bool
    {
        return $this->available() && apcu_store($key, $value, $ttl);
    }

    public function delete(string $key): void
    {
        if ($this->available()) {
            apcu_delete($key);
        }
    }

    public function increment(string $key, int $step): int|false
    {
        if (! $this->available()) {
            return false;
        }
        $value = apcu_inc($key, $step, $success);

        return $success ? (int) $value : false;
    }

    public function decrement(string $key, int $step): int|false
    {
        if (! $this->available()) {
            return false;
        }
        $value = apcu_dec($key, $step, $success);

        return $success ? (int) $value : false;
    }
}
