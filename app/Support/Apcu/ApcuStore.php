<?php

declare(strict_types=1);

namespace App\Support\Apcu;

/**
 * The few APCu calls the collection limiter needs, behind an interface so that the tests can stand in for a shared
 * or a per-process memory. {@see NativeApcuStore} is the real one.
 */
interface ApcuStore
{
    /** Whether APCu is loaded and enabled for this PHP process (`apc.enable_cli` decides for the command line). */
    public function available(): bool;

    /** The process that runs this request: two processes that see the same values share their memory. */
    public function processId(): int;

    public function fetch(string $key): mixed;

    /** Stores the value only when the key does not exist; the time to live counts from now. */
    public function add(string $key, mixed $value, int $ttl): bool;

    public function store(string $key, mixed $value, int $ttl): bool;

    /** Adds `$step` to an integer and returns the new value, or false when the key does not exist. */
    public function increment(string $key, int $step): int|false;

    public function decrement(string $key, int $step): int|false;
}
