# 013. Single-process scheduler

Status: proposed

## Context

The cron of an instance runs `php artisan schedule:run` every minute. Each `Schedule::command()` entry starts a PHP process of its own: every minute `rebuild-goals`, `journey-reports` and `update --requested`; every five minutes `aggregate`, `maintenance` and `rebuild-segments`; and at the top of each hour ten hourly purges on top of them. On shared hosting (CloudLinux LVE), the processes and the memory of an account are counted together, so this burst of processes is the most visible cost of an idle instance. The cron line is written in many crontabs (`CliPhp`, the cPanel provisioner, the documentation) and must not change.

## Decision

**One Core entry.** `routes/console.php` only declares `Schedule::call(...)->everyMinute()->name('perysee:tick')`. A `CallbackEvent` runs inside the `schedule:run` process. It calls `App\Scheduling\Tick`, which runs the due tasks of `App\Scheduling\CoreTasks` one after the other with `Artisan::call()`. Modules keep registering their tasks in Laravel's schedule through `ModuleProvider::schedule()`. `php artisan perysee:tick [-v]` runs the same service by hand.

**Registry.** `CoreTasks` lists each task with a stable name, its artisan command line (unchanged, options included), its cron expression and its position (the order of execution). The five-minute and every-minute tasks keep their frequency; the ten hourly tasks get distinct minutes that are not multiples of five (03, 09, 14, 21, 27, 33, 38, 44, 49, 56); the daily ones keep their times, and the license time is still drawn from the application key.

**Due by catch-up.** A task is due when the last occurrence of its expression, in the schedule timezone (`app.schedule_timezone`, otherwise `app.timezone`, as Laravel does), is later than the last occurrence it handled, stored in the cache. A cron that runs every five minutes therefore still runs the hourly tasks, a few minutes late, which an exact-minute match would miss forever. Without history (first tick, `cache:clear`, cache lost in an update), past occurrences are recorded as handled and only an occurrence on the current minute runs: no burst. The state lives in the cache, not the database: losing it only costs one skipped occurrence per task, and no migration is needed.

**Failures.** Each task runs in a `try`/`catch`; an exception or a non-zero exit code is reported and the next task runs. The occurrence is recorded even when the task failed: a broken task waits for its next occurrence instead of failing (and filling the log) every minute.

**Budget and overlap.** No task starts after 45 seconds; a task not started stays due and runs at the next tick. One cache lock (`perysee:tick`, 300 s) covers the whole tick; a concurrent tick does nothing. Laravel's `withoutOverlapping()` is not added: its mutex lives in the same cache with a 24-hour expiry, so a killed process would block the scheduler for a day, and two locks for one thing can disagree. Each task used to have `withoutOverlapping()`; the tick lock now covers all of them at once.

**The update runs elsewhere.** `perysee:update --requested` replaces the application's code; the tick must not go on running in a process whose files were replaced. The tick reads only whether an update is requested (`UpdateStatus::requested()`, the same read the command starts with, and the Docker exclusion of the command). If so, it starts `perysee:update --requested --yes` last, in a PHP command-line process found by `CliPhp` (never a web server binary), waits for it and stops. The command still decides and takes the request. A cache lock of 120 minutes (`perysee:tick:update`) keeps the former `withoutOverlapping(120)`.

**Re-entrance of the commands.** Running several commands in one process was checked: none keeps static state, calls `exit()`, or changes the configuration; the MariaDB named locks (`GET_LOCK`) of the aggregation, maintenance, segments and goals are released in `finally` blocks; `Artisan::call()` gives each command a fresh buffered output and returns its exit code; Laravel's console application rethrows exceptions instead of exiting. Domain events published "after the response" now fire when `schedule:run` ends instead of when each command ended.

## Consequences

- One PHP process per minute instead of up to sixteen at the top of an hour (eighteen when a daily task falls on it); the idle tick costs the same queries and transactions as the commands it runs (`IdleSchedulerCostTest`).
- The tasks run sequentially: a slow task delays the others in the same minute, bounded by the 45-second budget. Memory is shared by the tasks of a tick.
- `schedule:list` shows `perysee:tick` and the module tasks only; the list of Core tasks is `CoreTasks` and DEVELOPMENT.md.
- The heartbeat is still written by `perysee:maintenance`, so the health page and `SchedulerCheck` are unchanged.
- An hourly task runs at its own minute, not at the top of the hour; tests that checked `0 * * * *` now check the registry.
