<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Analytics\Aggregation\SessionCloser;
use App\Analytics\Maintenance\AggregationLock;
use Illuminate\Console\Command;

/**
 * Closes the sessions idle for 30 minutes: exit pages and engaged sessions (sessions mode). Runs every five minutes
 * after the aggregation; an idle pass is a single indexed read.
 */
class CloseSessions extends Command
{
    /** Batches per run: a long backlog is worked off over several runs instead of holding the scheduler. */
    private const MAX_BATCHES = 20;

    protected $signature = 'perysee:close-sessions {--limit=500 : Maximum sessions closed per batch}';

    protected $description = 'Record the exit page and the engagement of sessions idle for 30 minutes, in bounded batches';

    public function handle(SessionCloser $closer): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);
        if ($limit === false) {
            $this->error('Use a limit between 1 and 5000.');

            return self::FAILURE;
        }
        $now = now('UTC');
        if (! $closer->due($now)) {
            return self::SUCCESS;
        }
        $lock = new AggregationLock;
        if (! $lock->acquire()) {
            $this->info('Aggregation is active; sessions will be closed next time.');

            return self::SUCCESS;
        }
        try {
            $this->info('Closed '.$closer->close($now, $limit, self::MAX_BATCHES).' sessions.');

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
