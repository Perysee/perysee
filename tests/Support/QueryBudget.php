<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * Counts the SQL statements of a piece of work and holds it to a budget. Transaction control is left out, since SQLite
 * and MariaDB do not report BEGIN and COMMIT the same way. Set PERYSEE_MEASURE_BUDGETS=1 to print every count, which
 * is how a budget is set: the measured level and a small margin, the measure written next to it.
 */
trait QueryBudget
{
    /**
     * The statements run by `$work`, lowercased, in order.
     *
     * @return list<string>
     */
    protected function queriesDuring(callable $work): array
    {
        $queries = [];
        $listening = true;
        DB::listen(function ($query) use (&$queries, &$listening): void {
            if ($listening) {
                $queries[] = strtolower($query->sql);
            }
        });
        try {
            $work();
        } finally {
            // DB::listen cannot be removed: the listener goes quiet once the work is done.
            $listening = false;
        }

        return array_values(array_filter($queries, fn (string $sql): bool => ! preg_match('/^(begin|commit|rollback|savepoint|release)/', $sql)));
    }

    /**
     * Runs `$work` and fails when it makes more than `$max` statements, listing them.
     *
     * @return list<string> the statements, for finer assertions
     */
    protected function assertQueryBudget(int $max, callable $work, string $label = ''): array
    {
        $queries = $this->queriesDuring($work);
        if (getenv('PERYSEE_MEASURE_BUDGETS')) {
            fwrite(STDERR, sprintf("\n[budget] %s (%s): %d / %d", $label !== '' ? $label : $this->name(), DB::getDriverName(), count($queries), $max));
        }
        $this->assertLessThanOrEqual($max, count($queries), sprintf("%s made %d queries, budget %d:\n%s", $label, count($queries), $max, implode("\n", $queries)));

        return $queries;
    }

    /** The budget of the database engine running the tests. */
    protected function budget(int $sqlite, int $mariadb): int
    {
        return in_array(DB::getDriverName(), ['mariadb', 'mysql'], true) ? $mariadb : $sqlite;
    }
}
