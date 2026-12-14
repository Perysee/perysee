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

declare(strict_types=1);

namespace App\Funnels;

use App\Analytics\Privacy\NormalizePath;
use App\Goals\GoalDefinition;
use App\Goals\PathMatcher;
use App\Modules\ModuleApi;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A checked funnel definition: a name and MIN_STEPS to MAX_STEPS ordered steps, each a page path or a named event
 * with an optional label. A path step may compare by prefix or pattern ({@see PathMatcher}, since 0.14.0). Built only from input through fromInput(), which applies the rules of the funnel form.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final readonly class FunnelDefinition
{
    public const MIN_STEPS = 2;

    public const MAX_STEPS = 8;

    /** @param list<array{type: string, value: string, match?: string, label?: string}> $steps "match" is absent for an exact step. */
    private function __construct(
        public string $name,
        public array $steps,
    ) {}

    /**
     * @param  array<string, mixed>  $input  name and steps, a list of {type: path|event, value, match?, label?};
     *                                       match (exact, prefix or wildcard) only for a path step.
     *
     * @throws ValidationException with the messages of the funnel form, on keys such as "steps.1.value".
     */
    public static function fromInput(array $input): self
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'steps' => ['required', 'array', 'list', 'min:'.self::MIN_STEPS, 'max:'.self::MAX_STEPS],
            'steps.*' => ['array:type,value,match,label'],
            'steps.*.type' => ['required', 'in:path,event'],
            'steps.*.value' => ['required', 'string', 'max:512'],
            'steps.*.match' => ['sometimes', 'nullable', 'in:'.implode(',', PathMatcher::MODES)],
            'steps.*.label' => ['nullable', 'string', 'max:100'],
        ])->validate();

        $steps = [];
        foreach ($data['steps'] as $index => $step) {
            $match = $step['match'] ?? 'exact';
            if ($step['type'] === 'path') {
                // The stars of a pattern pass through the normalisation unchanged.
                $step['value'] = app(NormalizePath::class)($step['value']);
                if (! PathMatcher::validPattern($match, $step['value'])) {
                    throw ValidationException::withMessages(['steps.'.$index.'.value' => GoalDefinition::PATTERN_MESSAGE]);
                }
            } elseif ($match !== 'exact') {
                throw ValidationException::withMessages(['steps.'.$index.'.match' => GoalDefinition::MATCH_MESSAGE]);
            } elseif (! preg_match(GoalDefinition::EVENT_NAME, $step['value'])) {
                throw ValidationException::withMessages(['steps.'.$index.'.value' => GoalDefinition::EVENT_NAME_MESSAGE]);
            }
            $clean = ['type' => $step['type'], 'value' => $step['value']];
            // An exact step is stored as before 0.14.0, so the versions written earlier and now read the same.
            if ($match !== 'exact') {
                $clean['match'] = $match;
            }
            if (! empty($step['label'])) {
                $clean['label'] = $step['label'];
            }
            $steps[] = $clean;
        }

        return new self(trim($data['name']), $steps);
    }

    /** The steps as stored in funnel_versions. */
    public function stepsJson(): string
    {
        return json_encode($this->steps, JSON_THROW_ON_ERROR);
    }
}
