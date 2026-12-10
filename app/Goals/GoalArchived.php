<?php

declare(strict_types=1);

namespace App\Goals;

use App\Modules\ModuleApi;
use RuntimeException;

/**
 * An archived goal keeps its history but no longer takes new versions.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final class GoalArchived extends RuntimeException
{
    public function __construct(public readonly int $goalId)
    {
        parent::__construct('Goal '.$goalId.' is archived.');
    }
}
