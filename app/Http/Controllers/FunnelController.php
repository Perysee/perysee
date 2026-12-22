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

use App\Analytics\Privacy\NormalizePath;
use App\Analytics\Reporting\JourneyReports;
use App\Analytics\Reporting\Reports;
use App\Funnels\ArchiveFunnel;
use App\Funnels\CreateFunnel;
use App\Funnels\FunnelArchived;
use App\Funnels\FunnelDefinition;
use App\Funnels\UpdateFunnel;
use App\Goals\GoalDefinition;
use App\Http\Concerns\AppliesHomeDefaults;
use App\Models\Website;
use App\Support\Ui;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FunnelController extends Controller
{
    use AppliesHomeDefaults;

    private function authorizeSite(Website $site, bool $write = false): void
    {
        Gate::authorize($write ? 'manageMeasurement' : 'view', $site);
        abort_if($site->deleting_at, 404);
    }

    private function definition(Website $site, int $id): object
    {
        return DB::table('funnels')->where('website_id', $site->id)->where('id', $id)->firstOrFail();
    }

    public function index(Request $request, Website $website, Reports $reports): Response
    {
        $this->authorizeSite($website);
        $funnels = DB::table('funnels')->where('website_id', $website->id)->orderBy('name')->get()->map(fn ($funnel) => (array) $funnel + ['url' => route('sites.funnels.show', [$website, $funnel->id]), 'update_url' => route('sites.funnels.update', [$website, $funnel->id]), 'archive_url' => route('sites.funnels.archive', [$website, $funnel->id])]);

        return Ui::render('funnels', ['website' => $website, 'funnels' => $funnels, 'period' => $this->periodWithDefault($request, $reports, $website), 'createUrl' => route('sites.funnels.store', $website), 'prefill' => $this->prefill($request)]);
    }

    public function store(Request $request, Website $website, CreateFunnel $create): RedirectResponse
    {
        $this->authorizeSite($website, true);
        $id = $create($website, FunnelDefinition::fromInput($request->all()));

        return redirect()->route('sites.funnels.show', [$website, $id]);
    }

    public function update(Request $request, Website $website, int $funnel, UpdateFunnel $update): RedirectResponse
    {
        $this->authorizeSite($website, true);
        $this->definition($website, $funnel);
        try {
            $update($website, $funnel, FunnelDefinition::fromInput($request->all()));
        } catch (FunnelArchived) {
            abort(409);
        }

        return redirect()->route('sites.funnels.show', [$website, $funnel])->with('status', 'New funnel version saved. Earlier definitions remain available.');
    }

    public function archive(Website $website, int $funnel, ArchiveFunnel $archive): RedirectResponse
    {
        $this->authorizeSite($website, true);
        $this->definition($website, $funnel);
        $archive($website, $funnel);

        return redirect()->route('sites.funnels.index', $website)->with('status', 'Funnel archived.');
    }

    public function show(Request $request, Website $website, int $funnel, Reports $reports, JourneyReports $jobs): Response
    {
        $this->authorizeSite($website);
        $definition = $this->definition($website, $funnel);
        $request->validate(['version' => ['sometimes', 'integer', 'min:1']]);
        $version = DB::table('funnel_versions')->where('funnel_id', $funnel)->where('version', $request->integer('version', $definition->current_version))->firstOrFail();
        $this->applyPeriodDefault($request);
        $period = $reports->period($request, $website);
        $steps = json_decode($version->steps, true, flags: JSON_THROW_ON_ERROR);
        $job = $website->tracking_mode === 'sessions' ? $jobs->request($website, ['kind' => 'funnel', 'funnel_id' => $funnel, 'version' => $version->version, 'steps' => $steps, ...$this->payload($period)]) : null;

        return Ui::render('funnel.report', ['website' => $website, 'period' => $period, 'funnel' => (array) $definition, 'steps' => $steps, 'versions' => DB::table('funnel_versions')->where('funnel_id', $funnel)->orderByDesc('version')->pluck('version'), 'version' => $version->version, 'job' => $job ? $jobs->publicStatus($job) : null, 'worth' => $jobs->worth($job), 'reportLinks' => $this->links($website, $job), 'updateUrl' => route('sites.funnels.update', [$website, $funnel]), 'archiveUrl' => route('sites.funnels.archive', [$website, $funnel]), 'calculateUrl' => route('sites.funnels.calculate', [$website, $funnel])]);
    }

    public function journeys(Request $request, Website $website, Reports $reports, JourneyReports $jobs): Response
    {
        $this->authorizeSite($website);
        $data = $request->validate(['start_type' => ['sometimes', 'in:path,event'], 'start_value' => ['sometimes', 'string', 'max:512']]);
        $start = ['type' => $data['start_type'] ?? 'path', 'value' => $data['start_value'] ?? '/'];
        if ($start['type'] === 'path') {
            $start['value'] = app(NormalizePath::class)($start['value']);
        } else {
            validator($start, ['value' => ['regex:'.GoalDefinition::EVENT_NAME]])->validate();
        }
        $this->applyPeriodDefault($request);
        $period = $reports->period($request, $website);
        $job = $website->tracking_mode === 'sessions' ? $jobs->request($website, ['kind' => 'journey', 'start' => $start, ...$this->payload($period)]) : null;

        return Ui::render('journeys', ['website' => $website, 'period' => $period, 'start' => $start, 'calculateUrl' => route('sites.journeys.calculate', $website), 'job' => $job ? $jobs->publicStatus($job) : null, 'worth' => $jobs->worth($job), 'reportLinks' => $this->links($website, $job)]);
    }

    /**
     * A funnel to start from, given as ?name=…&steps[0][type]=path&steps[0][value]=/… (the link of a journey). Only a
     * definition the funnel form would accept is returned; anything else is ignored.
     *
     * @return array{name: string, steps: list<array<string, string>>}|null
     */
    private function prefill(Request $request): ?array
    {
        if (! $request->has('steps')) {
            return null;
        }
        try {
            $definition = FunnelDefinition::fromInput(['name' => (string) $request->query('name', ''), 'steps' => $request->query('steps')]);
        } catch (ValidationException) {
            return null;
        }

        return ['name' => $definition->name, 'steps' => $definition->steps];
    }

    private function payload(array $period): array
    {
        return ['from' => $period['start']->toDateTimeString(), 'to' => $period['end']->toDateTimeString(), 'filters' => $period['filters']];
    }

    private function links(Website $site, ?object $job): array
    {
        return $job ? ['request' => route('sites.journeys.calculate', $site), 'status' => route('sites.journeys.status', [$site, $job->id]), 'export' => route('sites.journeys.export', [$site, $job->id])] : [];
    }

    public function calculate(Request $request, Website $website, ?int $funnel = null): RedirectResponse
    {
        $this->authorizeSite($website);
        if ($funnel !== null) {
            $this->definition($website, $funnel);
        }
        $parameters = $request->only(['from', 'to', 'period', 'filters', 'version', 'start_type', 'start_value']);

        return redirect()->route($funnel === null ? 'sites.journeys' : 'sites.funnels.show', ['website' => $website, ...($funnel !== null ? ['funnel' => $funnel] : []), ...$parameters], 303);
    }

    public function status(Website $website, int $report, JourneyReports $jobs): JsonResponse
    {
        $this->authorizeSite($website);

        return response()->json($jobs->publicStatus(DB::table('journey_reports')->where('website_id', $website->id)->where('id', $report)->firstOrFail()))->header('Cache-Control', 'no-store, private');
    }

    public function export(Website $website, int $report): StreamedResponse
    {
        $this->authorizeSite($website);
        $job = DB::table('journey_reports')->where('website_id', $website->id)->where('id', $report)->firstOrFail();
        abort_unless($job->status === 'ready', 409);
        $result = json_decode($job->result, true, flags: JSON_THROW_ON_ERROR);

        return response()->streamDownload(function () use ($result, $website): void {
            $stream = fopen('php://output', 'w');
            if ($website->is_demo) {
                fputcsv($stream, ['# demonstration data: synthetic events'], escape: '');
            }
            $safe = fn ($value) => preg_match('/^[\s]*[=+@-]/u', (string) $value) ? "'".$value : $value;
            if ($result['steps']) {
                fputcsv($stream, ['step', 'sessions', 'step_rate_percent', 'abandoned', 'pending'], escape: '');
                foreach ($result['steps'] as $row) {
                    fputcsv($stream, array_map($safe, [$row['label'], $row['count'], $row['rate'], $row['abandoned'], $row['pending']]), escape: '');
                }
            } else {
                $labels = array_column($result['nodes'], 'label', 'name');
                fputcsv($stream, ['source_id', 'source', 'target_id', 'target', 'sessions'], escape: '');
                foreach ($result['links'] as $link) {
                    fputcsv($stream, array_map($safe, [$link['source'], $labels[$link['source']], $link['target'], $labels[$link['target']], $link['value']]), escape: '');
                }
            }
            fclose($stream);
        }, 'perysee-journey-'.$report.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    private function periodWithDefault(Request $request, Reports $reports, Website $website): array
    {
        $this->applyPeriodDefault($request);

        return $reports->period($request, $website);
    }
}
