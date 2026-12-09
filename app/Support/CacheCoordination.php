<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

final class CacheCoordination implements BatchThrottle, Coordination
{
    public function throttle(string $key, int $maxAttempts, int $decaySeconds): bool
    {
        return $this->throttleMany($key, $maxAttempts, $decaySeconds, 1);
    }

    public function throttleMany(string $key, int $maxAttempts, int $decaySeconds, int $hits): bool
    {
        $hits = max(1, $hits);
        // Refused when the attempts already counted plus this group would pass the limit.
        if ($hits > $maxAttempts || RateLimiter::tooManyAttempts($key, $maxAttempts - $hits + 1)) {
            return false;
        }
        RateLimiter::increment($key, $decaySeconds, $hits);

        return true;
    }

    public function failure(string $name): void
    {
        try {
            Cache::add('analytics:'.$name, 0, now()->addDays(7));
            Cache::increment('analytics:'.$name);
        } catch (Throwable) {
            // A diagnostic must never replace the original collection failure.
        }
    }

    public function failures(string $name): int
    {
        return (int) Cache::get('analytics:'.$name, 0);
    }
}
