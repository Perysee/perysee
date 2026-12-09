<?php

use App\Scheduling\Tick;
use Illuminate\Support\Facades\Schedule;

// The Core tasks run one after the other inside this process (ADR 013): see App\Scheduling\CoreTasks for the list and
// their times. Overlapping ticks are excluded by the tick's own cache lock, not by withoutOverlapping(). Modules still
// register their tasks in this schedule (ModuleProvider::schedule()).
Schedule::call(fn () => app(Tick::class)->run())->everyMinute()->name('perysee:tick');
