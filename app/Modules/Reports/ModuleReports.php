<?php

declare(strict_types=1);

namespace App\Modules\Reports;

use App\Analytics\Diagnostics\SiteActivity;
use App\Analytics\Reporting\GoalReports;
use App\Analytics\Reporting\PeriodResolver;
use App\Analytics\Reporting\ReportPresenter;
use App\Analytics\Reporting\Reports;
use App\Models\Website;
use App\Modules\ModuleApi;
use App\Modules\ModuleExtensions;
use App\Modules\ModuleRegistry;
use App\Modules\ModuleScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * Read-only figures of a site for a module (an assistant, alerts, PDF reports): the numbers of the interface, read from
 * the consolidated statistics, never from the content of collected events. Results are plain arrays already filtered by
 * the allow-lists of the read API, with at most MAX_ROWS rows.
 *
 * Usage: `app(ModuleReports::class)->for('my-module')->totals($siteId, $from, $to)`. A period is [from, to) in any time
 * zone, read as the local days of the site it covers; a period ending after today ends today. Every method returns []
 * when the site does not exist, is being deleted, or when the module is not enabled or not active for that site
 * (ModuleScope), and for an invalid period.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::READ_API_SINCE}.
 */
final class ModuleReports
{
    public const MAX_ROWS = 100;

    /** Breakdowns a module may read, by their name in the interface. */
    /** Entries and exits count sessions, in sessions mode only. */
    public const BREAKDOWNS = ['pages' => 'path', 'entries' => 'entry_path', 'exits' => 'exit_path', 'sources' => 'source', 'countries' => 'country', 'devices' => 'device'];

    private ?string $module = null;

    public function __construct(
        private readonly Reports $reports,
        private readonly ReportPresenter $presenter,
        private readonly GoalReports $goals,
        private readonly PeriodResolver $periods,
    ) {}

    /** The figures as the given module may read them: its own id, as in module.json. */
    public function for(string $module): self
    {
        $scoped = clone $this;
        $scoped->module = $module;

        return $scoped;
    }

    /**
     * Pageviews, sessions and engaged sessions (null when the site did not measure them), custom events and conversions of the active goals
     * (null outside sessions mode), with the local period and the availability of sessions, dimensions and countries.
     *
     * @return array{period?: array{from: string, to: string, timezone: string}, pageviews?: int, sessions?: int|null, engaged_sessions?: int|null, custom_events?: int, conversions?: int|null, availability?: array<string, string>}
     */
    public function totals(int $siteId, Carbon $from, Carbon $to): array
    {
        return $this->read($siteId, $from, $to, function (Website $site, array $period): array {
            $overview = $this->presenter->overviewOf($this->reports->overview($site, $period));
            $goals = $this->goals->activeWithConversions($site, $period);
            $conversions = $site->tracking_mode === 'sessions' ? array_sum(array_column($goals, 'conversions')) : null;

            return ['period' => $overview['period'], 'pageviews' => $overview['totals']['pageviews'], 'sessions' => $overview['totals']['sessions'], 'engaged_sessions' => $overview['totals']['engaged_sessions'], 'custom_events' => $overview['totals']['custom_events'], 'conversions' => $conversions, 'availability' => $overview['availability']];
        });
    }

    /**
     * One point per local day or per hour (hours need a period of one local day), as the read API gives them.
     *
     * @param  'day'|'hour'  $granularity
     * @return list<array{date: string, label: string, pageviews: int, custom_events: int, sessions: int|null, session_availability: string|null}>
     *
     * @throws InvalidArgumentException for another granularity, or a period of more than MAX_ROWS points.
     */
    public function series(int $siteId, Carbon $from, Carbon $to, string $granularity = 'day'): array
    {
        if (! in_array($granularity, ['day', 'hour'], true)) {
            throw new InvalidArgumentException('The granularity is "day" or "hour".');
        }

        return $this->read($siteId, $from, $to, function (Website $site, array $period): array {
            if ($period['granularity'] === 'day' && Carbon::parse($period['from'])->diffInDays(Carbon::parse($period['to'])) + 1 > self::MAX_ROWS) {
                throw new InvalidArgumentException('A daily series has at most '.self::MAX_ROWS.' points: ask for a shorter period.');
            }

            return $this->presenter->apiPoints($this->reports->series($site, $period));
        }, $granularity);
    }

    /**
     * The largest values of a breakdown over the period, largest first: {value, count}, and for sources the provider
     * fields of the read API.
     *
     * @param  'pages'|'sources'|'countries'|'devices'  $dimension
     * @return list<array<string, mixed>>
     *
     * @throws InvalidArgumentException for a breakdown that is not in BREAKDOWNS.
     */
    public function breakdown(int $siteId, Carbon $from, Carbon $to, string $dimension, int $limit = 20): array
    {
        $type = self::BREAKDOWNS[$dimension] ?? throw new InvalidArgumentException('Unknown breakdown "'.$dimension.'": use one of '.implode(', ', array_keys(self::BREAKDOWNS)).'.');
        $limit = max(1, min($limit, self::MAX_ROWS));

        return $this->read($siteId, $from, $to, fn (Website $site, array $period): array => array_slice($this->reports->dimensions($site, $period, $type), 0, $limit));
    }

    /**
     * Every active goal in its current version with its conversions (null outside sessions mode) and hits.
     *
     * @return list<array{id: int, name: string, version: int, type: string, value: string, match: string, conversions: int|null, hits: int}>
     */
    public function goals(int $siteId, Carbon $from, Carbon $to): array
    {
        return $this->read($siteId, $from, $to, fn (Website $site, array $period): array => array_slice($this->goals->activeWithConversions($site, $period), 0, self::MAX_ROWS));
    }

    /**
     * The period against an earlier one, per metric: both totals, the difference, and a percentage only when the rules
     * of the home page allow it (percent_allowed and reason: rebuilding, unavailable, partial_coverage, config_change,
     * current_period, previous_zero). The client never computes a percentage the server refused.
     *
     * @return array{period?: array{from: string, to: string}, previous_period?: array{from: string, to: string}, metrics?: array<string, array{current: int|null, previous: int|null, difference: int|null, percent: float|null, percent_allowed: bool, reason: string|null}>}
     */
    public function compare(int $siteId, Carbon $from, Carbon $to, Carbon $previousFrom, Carbon $previousTo): array
    {
        return $this->read($siteId, $from, $to, function (Website $site, array $period) use ($previousFrom, $previousTo): array {
            $previous = $this->period($site, $previousFrom, $previousTo);
            if ($previous === null) {
                return [];
            }
            $current = $this->reports->overview($site, $period);
            $comparison = $this->reports->comparison($site, $period, $current, totalsOnly: true, previous: $previous);
            $metrics = [];
            foreach (['pageviews', 'sessions', 'custom_events'] as $metric) {
                $now = $current['totals'][$metric];
                $before = $comparison['totals'][$metric] ?? null;
                $verdict = $comparison['reliability'][$metric];
                $difference = $now === null || $before === null ? null : $now - $before;
                $percent = $verdict['percent_allowed'] && $difference !== null && $before > 0 ? round($difference / $before * 100, 1) : null;
                $metrics[$metric] = ['current' => $now, 'previous' => $before, 'difference' => $difference, 'percent' => $percent, 'percent_allowed' => $verdict['percent_allowed'], 'reason' => $verdict['reason']];
            }

            return ['period' => ['from' => $period['from'], 'to' => $period['to']], 'previous_period' => ['from' => $previous['from'], 'to' => $previous['to']], 'metrics' => $metrics];
        });
    }

    /**
     * When each site last received an event (its time only, never its content) and the state the sidebar shows:
     * "silent" for a site heard before and quiet for a few days, "waiting" for one never heard, null otherwise. Sites
     * that are missing, being deleted or outside the module's selection are left out. Two queries for any number of
     * sites (at most 500 a call).
     *
     * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::PRINT_DOCUMENT_SINCE}.
     *
     * @param  list<int>  $siteIds
     * @return array<int, array{last_event_at: string|null, state: 'silent'|'waiting'|null}>
     */
    public function activity(array $siteIds): array
    {
        $sites = $this->sites(array_slice($siteIds, 0, 500));
        if ($sites->isEmpty()) {
            return [];
        }
        $last = SiteActivity::lastEvents($sites);
        $activity = [];
        foreach ($sites as $site) {
            $at = $last[$site->id] ?? null;
            $activity[$site->id] = ['last_event_at' => $at?->toIso8601String(), 'state' => match (true) {
                SiteActivity::isSilent($site, $at) => 'silent',
                $site->first_collected_at === null && ! $site->is_demo && $at === null => 'waiting',
                default => null,
            }];
        }

        return $activity;
    }

    /**
     * The brand the interface gives the site (a client brand of the white label module, else the instance brand):
     * its name and accent colour, to group or label sites. [] when the site is not readable by the module.
     *
     * @api Part of module API 1, see {@see self::activity()}.
     *
     * @return array{name?: string, accent?: string|null}
     */
    public function brand(int $siteId): array
    {
        $site = $this->sites([$siteId])->first();
        if ($site === null) {
            return [];
        }
        $branding = app(ModuleExtensions::class)->branding($site);

        return ['name' => $branding['name'], 'accent' => $branding['accent']];
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Website>
     */
    private function sites(array $ids): Collection
    {
        if ($this->module === null) {
            throw new LogicException('Name the module first: app(ModuleReports::class)->for(\'my-module\').');
        }

        return Website::query()->whereIn('id', $ids)->whereNull('deleting_at')->get()->filter(fn (Website $site): bool => $this->allowed($site))->values();
    }

    /**
     * @param  \Closure(Website, array<string, mixed>): array<mixed>  $read
     * @return array<mixed>
     */
    private function read(int $siteId, Carbon $from, Carbon $to, \Closure $read, ?string $granularity = null): array
    {
        if ($this->module === null) {
            throw new LogicException('Name the module first: app(ModuleReports::class)->for(\'my-module\').');
        }
        $site = Website::query()->whereKey($siteId)->whereNull('deleting_at')->first();
        if ($site === null || ! $this->allowed($site)) {
            return [];
        }
        $period = $this->period($site, $from, $to, $granularity);

        return $period === null ? [] : $read($site, $period);
    }

    private function allowed(Website $site): bool
    {
        if ($this->module === ReportSources::CORE) {
            return true;
        }

        return (app(ModuleRegistry::class)->all()[$this->module]->enabled ?? false) && app(ModuleScope::class)->isActiveFor($this->module, $site);
    }

    /** The local days of the site covered by [from, to), ending today at the latest; null when there is none. */
    private function period(Website $site, Carbon $from, Carbon $to, ?string $granularity = null): ?array
    {
        $first = $from->copy()->setTimezone($site->timezone)->toDateString();
        // The last instant belongs to the previous local day.
        $last = min($to->copy()->subSecond()->setTimezone($site->timezone)->toDateString(), now($site->timezone)->toDateString());
        if ($last < $first) {
            return null;
        }
        try {
            return $this->periods->fromRange($site, $first, $last, $granularity);
        } catch (ValidationException) {
            return null;
        }
    }
}
