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

use App\Support\Apcu\ApcuStore;

/**
 * An APCu for the tests. Each instance is one PHP process: `$memory` is shared by the processes of a shared APCu
 * (PHP-FPM), or private to one process (CGI, some LSAPI setups). Lifetimes follow the clock of the tests.
 */
final class FakeApcuStore implements ApcuStore
{
    /** @var array<string, array{value: mixed, until: int}> */
    public array $local = [];

    /** @param  \ArrayObject<string, array{value: mixed, until: int}>|null  $memory  the memory shared with other processes, or null for a private one */
    public function __construct(public int $pid = 1000, private ?\ArrayObject $memory = null, private readonly bool $available = true) {}

    public static function shared(): \ArrayObject
    {
        return new \ArrayObject;
    }

    public function available(): bool
    {
        return $this->available;
    }

    public function processId(): int
    {
        return $this->pid;
    }

    public function fetch(string $key): mixed
    {
        $entry = $this->entry($key);

        return $entry === null ? false : $entry['value'];
    }

    public function add(string $key, mixed $value, int $ttl): bool
    {
        if ($this->entry($key) !== null) {
            return false;
        }

        return $this->store($key, $value, $ttl);
    }

    public function store(string $key, mixed $value, int $ttl): bool
    {
        $this->write($key, ['value' => $value, 'until' => $ttl > 0 ? now()->getTimestamp() + $ttl : PHP_INT_MAX]);

        return true;
    }

    public function delete(string $key): void
    {
        if ($this->memory !== null) {
            unset($this->memory[$key]);
        } else {
            unset($this->local[$key]);
        }
    }

    public function increment(string $key, int $step): int|false
    {
        $entry = $this->entry($key);
        if ($entry === null) {
            return false;
        }
        $entry['value'] = (int) $entry['value'] + $step;
        $this->write($key, $entry);

        return $entry['value'];
    }

    public function decrement(string $key, int $step): int|false
    {
        return $this->increment($key, -$step);
    }

    /** @return array{value: mixed, until: int}|null */
    private function entry(string $key): ?array
    {
        $entry = $this->memory !== null ? ($this->memory[$key] ?? null) : ($this->local[$key] ?? null);

        return $entry !== null && $entry['until'] > now()->getTimestamp() ? $entry : null;
    }

    private function write(string $key, array $entry): void
    {
        if ($this->memory !== null) {
            $this->memory[$key] = $entry;
        } else {
            $this->local[$key] = $entry;
        }
    }
}
