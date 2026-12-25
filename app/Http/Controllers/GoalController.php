<?php

/**
 * This file is part of Perysee.
 *
 * Copyright (C) 2026 Matteo Ribardière
 * SPDX-License-Identifier: AGPL-3.0-only WITH AdditionRef-Perysee-Module-Exception
 *
 * Perysee is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3, with the
 * Perysee Module Exception. See LICENSE and MODULE-EXCEPTION.md.
 */

namespace App\Http\Controllers;

use App\Analytics\Insights\MainGoal;
use App\Analytics\InstanceHealth;
use App\Analytics\Reporting\GoalReports;
use App\Analytics\Reporting\GoalTargets;
use App\Analytics\Reporting\GoalTrends;
use App\Analytics\Reporting\Reports;
use App\Analytics\Reporting\SectionReports;
use App\Goals\ArchiveGoal;
use App\Goals\CreateGoal;
use App\Goals\GoalArchived;
use App\Goals\GoalDefinition;
use App\Goals\UpdateGoal;
use App\Http\Concerns\AppliesHomeDefaults;
use App\Models\Website;
use App\Support\CsvSafe;
use App\Support\Ui;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GoalController extends Controller
{
    use AppliesHomeDefaults;

    private function authorizeSite(Website $site, bool $write = false): void
    {
        Gate::authorize($write ? 'manageMeasurement' : 'view', $site);
        abort_if($site->deleting_at, 404);
    }

    private function definition(Website $site, int $id): object
    {
        return app(GoalReports::class)->definition($site, $id) ?? abort(404);
    }

    public function index(Request $request, Website $website, Reports $reports): Response
    {
        $this->authorizeSite($website);
        $versions = DB::table('goal_versions')->where('website_id', $website->id)->get()->keyBy(fn ($row) => $row->goal_id.'|'.$row->version);
        $goals = DB::table('goals')->where('website_id', $website->id)->orderBy('name')->get()->map(function ($goal) use ($website, $versions): ?array {
            // A goal whose current version row is gone is shown with its latest one rather than failing the list.
            $current = $versions->get($goal->id.'|'.$goal->current_version)
                ?? $versions->filter(fn ($row) => (int) $row->goal_id === (int) $goal->id)->sortByDesc('version')->first();
            if ($current === null) {
                return null;
            }
            $goal->current_version = (int) $current->version;

            return ['target' => app(GoalTargets::class)->progress($website, $goal)] + (array) $goal + ['type' => $current->type, 'value' => $current->value, 'match' => $current->match_mode ?? 'exact', 'threshold' => (int) $current->threshold, 'url' => route('sites.goals.show', [$website, $goal->id]), 'update_url' => route('sites.goals.update', [$website, $goal->id]), 'archive_url' => route('sites.goals.archive', [$website, $goal->id])];
        })->filter()->values();

        $this->applyPeriodDefault($request);
        $period = $reports->period($request, $website);
        $extra = app(SectionReports::class)->goals($website, $period, app(GoalTrends::class), $this->primary($goals));
        // Each active goal gains its movement (additive keys); archived ones keep their shape.
        $goals = $goals->map(fn (array $goal): array => isset($extra['trends'][$goal['id']]) ? $goal + $extra['trends'][$goal['id']] : $goal);

        return Ui::render('goals', ['website' => $website, 'goals' => $goals, 'worth' => $extra['worth'], 'limit' => CreateGoal::MAX_ACTIVE, 'period' => $period, 'createUrl' => route('sites.goals.store', $website), 'previewUrl' => route('sites.goals.preview', $website)]);
    }

    public function store(Request $request, Website $website, CreateGoal $create): RedirectResponse
    {
        $this->authorizeSite($website, true);
        $id = $create($website, GoalDefinition::fromInput($request->all()));

        return redirect()->route('sites.goals.show', [$website, $id]);
    }

    /** The monthly target of a goal: a number to reach, not part of what the goal counts, so it makes no version. */
    public function target(Request $request, Website $website, int $goal): RedirectResponse
    {
        $this->authorizeSite($website, true);
        $this->definition($website, $goal);
        $monthly = $request->validate(['monthly' => ['present', 'nullable', 'integer', 'min:1', 'max:100000000']])['monthly'];
        DB::table('goals')->where('website_id', $website->id)->where('id', $goal)->update(['monthly_target' => $monthly, 'updated_at' => now('UTC')]);

        return back();
    }

    public function update(Request $request, Website $website, int $goal, UpdateGoal $update): RedirectResponse
    {
        $this->authorizeSite($website, true);
        $this->definition($website, $goal);
        try {
            $update($website, $goal, GoalDefinition::fromInput($request->all()));
        } catch (GoalArchived) {
            abort(409);
        }

        return redirect()->route('sites.goals.show', [$website, $goal])->with('status', 'New goal version saved. Earlier definitions remain available.');
    }

    /** The most viewed paths of the last 30 days that a path goal would count, while its definition is being typed. */
    public function preview(Request $request, Website $website, GoalReports $goals): JsonResponse
    {
        $this->authorizeSite($website);
        $definition = GoalDefinition::fromInput(['name' => 'preview', 'type' => 'path', 'match' => $request->query('match'), 'value' => $request->query('value')]);

        return response()->json(['data' => $goals->previewPaths($website, $definition->match, $definition->value)])->header('Cache-Control', 'no-store, private');
    }

    public function archive(Website $website, int $goal, ArchiveGoal $archive): RedirectResponse
    {
        $this->authorizeSite($website, true);
        $this->definition($website, $goal);
        $archive($website, $goal);

        return redirect()->route('sites.goals.index', $website)->with('status', 'Goal archived.');
    }

    /**
     * @return array{0: object, 1: object, 2: array<string, mixed>, 3: array<string, mixed>}
     */
    private function load(Request $request, Website $website, int $goal, Reports $reports, GoalReports $goals): array
    {
        $this->authorizeSite($website);
        $definition = $this->definition($website, $goal);
        $request->validate(['version' => ['sometimes', 'integer', 'min:1']]);
        $version = DB::table('goal_versions')->where('goal_id', $goal)->where('version', $request->integer('version', $definition->current_version))->firstOrFail();
        $this->applyPeriodDefault($request);
        $period = $reports->period($request, $website);

        return [$definition, $version, $period, $goals->report($website, $goal, $version->version, $period)];
    }

    public function show(Request $request, Website $website, int $goal, Reports $reports, GoalReports $goals): Response
    {
        [$definition, $version, $period, $report] = $this->load($request, $website, $goal, $reports, $goals);
        $query = $request->only(['period', 'from', 'to', 'filters', 'version']);

        return Ui::render('goal.report', ['website' => $website, 'period' => $period, 'goal' => (array) $definition, 'definition' => (array) $version, 'report' => $report, 'trend' => app(GoalTrends::class)->forReport($website, $goal, (int) $version->version, $period, $report), 'worth' => $this->worth($website, $goal, (int) $version->version, $period, $definition, $report), 'versions' => DB::table('goal_versions')->where('goal_id', $goal)->orderByDesc('version')->pluck('version'), 'version' => $version->version, 'target' => app(GoalTargets::class)->progress($website, $definition), 'targetUrl' => route('sites.goals.target', [$website, $goal]), 'updateUrl' => route('sites.goals.update', [$website, $goal]), 'previewUrl' => route('sites.goals.preview', $website), 'archiveUrl' => route('sites.goals.archive', [$website, $goal]), 'exportUrl' => route('sites.goals.export', ['website' => $website, 'goal' => $goal] + $query), 'apiUrl' => route('sites.goals.api', ['website' => $website, 'goal' => $goal] + $query), 'schedulerStopped' => app(InstanceHealth::class)->schedulerStopped()]);
    }

    /**
     * The first active goal by name, as the home and the campaigns read it, from the list already loaded.
     *
     * @return array{id: int, name: string}|null
     */
    private function primary($goals): ?array
    {
        $goal = $goals->first(fn (array $goal): bool => $goal['archived_at'] === null);

        return $goal ? ['id' => (int) $goal['id'], 'name' => $goal['name']] : null;
    }

    /** The goal screen's insight, for the goal the screen opens on: its rate and its conversions day by day (null otherwise). */
    private function worth(Website $website, int $goal, int $version, array $period, object $definition, array $report): ?array
    {
        if ($report['mode'] !== 'sessions' || $report['totals']['rate'] === null) {
            return null;
        }
        $entry = ['conversions' => $report['totals']['conversions'], 'sessions' => $report['totals']['sessions'], 'rate' => $report['totals']['rate'], 'series' => $report['series'], 'name' => $definition->name, 'url' => route('sites.goals.show', [$website, $goal], false)];

        return (new MainGoal)($website, $period, $entry);
    }

    public function api(Request $request, Website $website, int $goal, Reports $reports, GoalReports $goals): JsonResponse
    {
        [$definition, $version, $period, $report] = $this->load($request, $website, $goal, $reports, $goals);

        return response()->json(['goal' => ['id' => $definition->id, 'name' => $definition->name, 'archived' => $definition->archived_at !== null, 'version' => $version->version, 'type' => $version->type, 'value' => $version->value, 'threshold' => (int) $version->threshold, 'match' => $version->match_mode ?? 'exact'], 'period' => ['from' => $period['from'], 'to' => $period['to']]] + $report)->header('Cache-Control', 'no-store, private');
    }

    public function export(Request $request, Website $website, int $goal, Reports $reports, GoalReports $goals): StreamedResponse
    {
        [, $version, , $report] = $this->load($request, $website, $goal, $reports, $goals);

        return response()->streamDownload(function () use ($report, $website): void {
            $stream = fopen('php://output', 'w');
            if ($website->is_demo) {
                fputcsv($stream, ['# demonstration data: synthetic events'], escape: '');
            }
            // The value columns come last and only when a hit of the period carried a value, so an export without values keeps its shape.
            $valued = $report['amounts']['valued_hits'] > 0;
            fputcsv($stream, array_merge(['dimension', 'value', 'conversions', 'sessions', 'rate_percent'], $valued ? ['value_total', 'value_average'] : []), escape: '');
            fputcsv($stream, CsvSafe::row(array_merge(['total', 'all', $report['totals']['conversions'], $report['totals']['sessions'], $report['totals']['rate']], $valued ? [$report['amounts']['total'], $report['amounts']['average']] : [])), escape: '');
            foreach ($report['breakdown'] as $dimension => $rows) {
                foreach ($rows as $row) {
                    fputcsv($stream, CsvSafe::row(array_merge([$dimension, $row['label'], $row['conversions'], $row['sessions'], $row['rate']], $valued ? [$row['amount'], $row['average']] : [])), escape: '');
                }
            }
            fclose($stream);
        }, 'perysee-goal-'.$goal.'-v'.$version->version.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
