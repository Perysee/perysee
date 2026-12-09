<?php

declare(strict_types=1);

namespace App\Scheduling;

/**
 * One entry of {@see CoreTasks}: an artisan command line, exactly as it would be typed, and the cron expression of
 * its occurrences in the schedule timezone.
 */
final readonly class Task
{
    /**
     * @param  string  $name  Stable identifier: the tick records the last occurrence it handled under this name.
     * @param  bool  $replacesCode  The command replaces the application's code: it never runs inside the tick's process.
     */
    public function __construct(
        public string $name,
        public string $command,
        public string $expression,
        public bool $replacesCode = false,
    ) {}
}
