<?php

declare(strict_types=1);

namespace App\Scheduling;

use RuntimeException;

/** A task of the tick ended with a non-zero exit code; reported, and the tick goes on. */
final class TaskFailed extends RuntimeException
{
    public static function exitCode(Task $task, int $code, string $output): self
    {
        $output = trim($output);

        return new self("Scheduled task {$task->name} ({$task->command}) exited with code {$code}.".($output !== '' ? ' Output: '.mb_substr($output, -1000) : ''));
    }
}
