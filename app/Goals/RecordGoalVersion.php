<?php

declare(strict_types=1);

namespace App\Goals;

use App\Analytics\Aggregation\Goals;
use Illuminate\Support\Facades\DB;

/**
 * Writes one version of a goal and queues the count of the events that already exist. Runs inside the caller's
 * transaction.
 *
 * @internal
 */
final class RecordGoalVersion
{
    public function __construct(private readonly Goals $goals) {}

    public function __invoke(int $siteId, int $goalId, int $version, GoalDefinition $definition): void
    {
        $snapshot = (int) DB::table('events')->where('website_id', $siteId)->max('id');
        DB::table('goal_versions')->insert(['website_id' => $siteId, 'goal_id' => $goalId, 'version' => $version, 'type' => $definition->type, 'value' => $definition->value, 'threshold' => $definition->threshold, 'match_mode' => $definition->match, 'snapshot_id' => $snapshot, 'created_at' => now('UTC')]);
        // Events that already exist are counted by the scheduler; later ones by the aggregator.
        $this->goals->queueBackfill($siteId, $goalId, $version, $snapshot);
    }
}
