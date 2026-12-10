<?php

declare(strict_types=1);

namespace App\Funnels;

use App\Modules\ModuleApi;
use RuntimeException;

/**
 * An archived funnel keeps its history but no longer takes new versions.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final class FunnelArchived extends RuntimeException
{
    public function __construct(public readonly int $funnelId)
    {
        parent::__construct('Funnel '.$funnelId.' is archived.');
    }
}
