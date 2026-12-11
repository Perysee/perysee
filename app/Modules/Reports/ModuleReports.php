<?php

declare(strict_types=1);

namespace App\Modules\Reports;

use App\Analytics\Diagnostics\SiteActivity;
use App\Analytics\Reporting\GoalReports;
use App\Analytics\Reporting\PeriodResolver;
use App\Analytics\Reporting\ReportPresenter;
use App\Analytics\Reporting\Reports;
use App\Goals\GoalDefinition;
use App\Models\Website;
use App\Modules\ModuleApi;
use App\Modules\ModuleExtensions;
use App\Modules\ModuleRegistry;
use App\Modules\ModuleScope;
use App\Support\Integration\PlatformReport;
use App\Support\Ui;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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

    /** Rows and days of the reads added for an assistant: what a language model reads must stay short. */
    public const ASSISTANT_ROWS = 50;

    public const RECENT_DAYS = 90;

    /** Days searched by searchPaths: a 90-day search costs as much as the Pages report over 90 days (ADR 018). */
    public const SEARCH_DAYS = 30;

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
     * The names of the custom events received over the period (90 days at most, the latest ones), largest first:
     * {value, count}. Read from the consolidated statistics.
     *
     * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ASSISTANT_API_SINCE}.
     *
     * @return list<array{value: string, count: int}>
     */
    public function eventNames(int $siteId, Carbon $from, Carbon $to, int $limit = self::ASSISTANT_ROWS): array
    {
        $limit = max(1, min($limit, self::ASSISTANT_ROWS));

        return $this->read($siteId, $this->recent($from, $to), $to, fn (Website $site, array $period): array => array_slice(
            array_map(fn (array $row): array => ['value' => (string) $row['value'], 'count' => (int) $row['count']], $this->reports->dimensions($site, $period, 'event')),
            0, $limit,
        ));
    }

    /**
     * The paths seen over the last 30 days (SEARCH_DAYS) that contain a text (letters only, no wildcard: % and _ are literal),
     * most viewed first: {value, count}. An empty text gives the most viewed paths. One grouped read of the
     * consolidated statistics, on the primary key (site, day, type).
     *
     * @api Part of module API 1, see {@see self::eventNames()}.
     *
     * @return list<array{value: string, count: int}>
     */
    public function searchPaths(int $siteId, string $text, int $limit = self::ASSISTANT_ROWS): array
    {
        $limit = max(1, min($limit, self::ASSISTANT_ROWS));
        $text = mb_substr(trim($text), 0, 100);
        $to = now('UTC')->addDay();

        return $this->read($siteId, $to->copy()->subDays(self::SEARCH_DAYS + 1), $to, function (Website $site, array $period) use ($text, $limit): array {
            $query = DB::table('stats_dimension_daily')->where('website_id', $site->id)->whereBetween('stat_date', [$period['from'], $period['to']])->where('dimension_type', 'path');
            if ($text !== '') {
                $query->whereRaw("dimension_value LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text).'%']);
            }

            return $query->groupBy('dimension_value')->selectRaw('dimension_value AS value, SUM(metric_count) AS count')->orderByDesc('count')->orderBy('value')->limit($limit)->get()
                ->map(fn ($row): array => ['value' => (string) $row->value, 'count' => (int) $row->count])->all();
        });
    }

    /**
     * How many times each named event arrived over the period (90 days at most), counted in the consolidated
     * statistics, and whether some events of the site still wait for consolidation (they are not counted yet).
     *
     * @api Part of module API 1, see {@see self::eventNames()}.
     *
     * @param  list<string>  $names  at most 10
     * @return array{counts?: array<string, int>, pending?: bool}
     */
    public function eventCounts(int $siteId, array $names, Carbon $from, Carbon $to): array
    {
        $names = array_slice(array_values(array_unique(array_filter($names, fn ($name): bool => is_string($name) && preg_match(GoalDefinition::EVENT_NAME, $name) === 1))), 0, 10);

        return $this->read($siteId, $this->recent($from, $to), $to, function (Website $site, array $period) use ($names): array {
            $found = $names === [] ? collect() : DB::table('stats_dimension_daily')->where('website_id', $site->id)->whereBetween('stat_date', [$period['from'], $period['to']])->where('dimension_type', 'event')
                ->whereIn('dimension_value', array_map('strtolower', $names))->groupBy('dimension_value')->selectRaw('dimension_value AS value, SUM(metric_count) AS count')->pluck('count', 'value');
            $counts = [];
            foreach ($names as $name) {
                $counts[$name] = (int) ($found[strtolower($name)] ?? $found[$name] ?? 0);
            }

            return ['counts' => $counts, 'pending' => DB::table('events')->where('website_id', $site->id)->whereNull('processed_at')->exists()];
        });
    }

    /**
     * The values of one property of a named event over the period (90 days at most), most frequent first: how many
     * events carried it and the amount of those that had a value, in the site currency (ADR 008).
     *
     * @api Part of module API 1, see {@see self::eventNames()}.
     *
     * @return list<array{value: string, count: int, amount: float, valued: int}>
     */
    public function eventProperty(int $siteId, string $event, string $key, Carbon $from, Carbon $to, int $limit = self::ASSISTANT_ROWS): array
    {
        if (preg_match(GoalDefinition::EVENT_NAME, $event) !== 1 || preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $key) !== 1) {
            return [];
        }
        $limit = max(1, min($limit, self::ASSISTANT_ROWS));

        return $this->read($siteId, $this->recent($from, $to), $to, fn (Website $site, array $period): array => DB::table('stats_event_property_daily')
            ->where('website_id', $site->id)->where('event_name', strtolower($event))->where('prop_key', $key)->whereBetween('stat_date', [$period['from'], $period['to']])
            ->groupBy('prop_value')->selectRaw('prop_value AS value, SUM(metric_count) AS count, SUM(value_sum) AS amount, SUM(valued_count) AS valued')
            ->orderByDesc('count')->orderBy('value')->limit($limit)->get()
            ->map(fn ($row): array => ['value' => (string) $row->value, 'count' => (int) $row->count, 'amount' => round((int) $row->amount / 1000, 3), 'valued' => (int) $row->valued])->all());
    }

    /**
     * The report of one goal of the site in its current version, as its page shows it: totals, amounts (total,
     * valued hits, average, currency), daily series and breakdowns (each limited to 20 rows). [] for an unknown or
     * archived goal.
     *
     * @api Part of module API 1, see {@see self::eventNames()}.
     *
     * @return array<string, mixed>
     */
    public function goalReport(int $siteId, int $goalId, Carbon $from, Carbon $to): array
    {
        return $this->read($siteId, $from, $to, function (Website $site, array $period) use ($goalId): array {
            $definition = $this->goals->definition($site, $goalId);
            $version = $definition === null ? null : $this->goals->version($definition);
            if ($version === null || ($definition->archived_at ?? null) !== null) {
                return [];
            }
            $report = $this->goals->report($site, $goalId, (int) $version->version, $period);
            $report['breakdown'] = array_map(fn (array $rows): array => array_slice($rows, 0, 20), $report['breakdown']);
            unset($report['filters']);

            return ['goal' => ['id' => $goalId, 'name' => (string) $definition->name, 'version' => (int) $version->version]] + $report;
        });
    }

    /**
     * How the site is measured: the mode, the consent setting, the automatic tracking options, the allowed domains,
     * the currency and time zone, the snippet to install, and the platform its plugin reported (null when none did).
     *
     * @api Part of module API 1, see {@see self::eventNames()}.
     *
     * @return array{mode?: string, consent_required?: bool, auto?: array{outbound: bool, downloads: bool, not_found: bool}, allowed_domains?: list<string>, excluded_paths?: list<string>, currency?: string|null, timezone?: string, snippet?: string, platform?: array<string, mixed>|null}
     */
    public function trackingSetup(int $siteId): array
    {
        $site = $this->sites([$siteId])->first();
        if ($site === null) {
            return [];
        }

        return [
            'mode' => $site->tracking_mode, 'consent_required' => (bool) $site->consent_required,
            'auto' => ['outbound' => (bool) $site->track_outbound, 'downloads' => (bool) $site->track_downloads, 'not_found' => (bool) $site->track_404],
            'allowed_domains' => array_values($site->allowed_domains ?? []), 'excluded_paths' => array_values($site->excluded_paths ?? []),
            'currency' => $site->currency, 'timezone' => $site->timezone, 'snippet' => Ui::snippet($site),
            'platform' => app(PlatformReport::class)->of($site),
        ];
    }

    /** The start of a period of at most RECENT_DAYS days ending at $to. */
    private function recent(Carbon $from, Carbon $to): Carbon
    {
        $earliest = $to->copy()->subDays(self::RECENT_DAYS);

        return $from->lessThan($earliest) ? $earliest : $from;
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
