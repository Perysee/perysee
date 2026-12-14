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

namespace App\Goals;

use App\Analytics\Privacy\NormalizePath;
use App\Modules\ModuleApi;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A checked goal definition: what a goal counts and from how many hits a session converts. It is built only from
 * input through fromInput(), which applies the rules of the goal form, so an action never receives an unchecked value.
 *
 * @api Part of module API 1, available from the Perysee release named by {@see ModuleApi::ACTIONS_SINCE}.
 */
final readonly class GoalDefinition
{
    /** A named event as the tracker and the collector accept it. */
    public const EVENT_NAME = '/^[a-zA-Z][a-zA-Z0-9_.:-]{0,63}$/';

    public const EVENT_NAME_MESSAGE = 'Use a named event of at most 64 letters, digits, dots, underscores, colons or hyphens.';

    /** Since 0.14.0, shared with the path steps of a funnel. */
    public const PATTERN_MESSAGE = 'In a pattern, * stands for whole segments: write /thanks/* rather than /thanks*.';

    /** Since 0.14.0, shared with the steps of a funnel. */
    public const MATCH_MESSAGE = 'Only a page path can be compared by prefix or pattern.';

    private function __construct(
        public string $name,
        public string $type,
        public string $value,
        public int $threshold,
        /** How a path goal compares its value (PathMatcher::MODES); always "exact" for an event goal. */
        public string $match = 'exact',
    ) {}

    /**
     * @param  array<string, mixed>  $input  name, type (event|path), value, an optional threshold (1 to 1000) and,
     *                                       for a path, an optional match (exact, prefix or wildcard).
     *
     * @throws ValidationException with the messages of the goal form.
     */
    public static function fromInput(array $input): self
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:event,path'],
            'value' => ['required', 'string', 'max:512'],
            'threshold' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'match' => ['sometimes', 'nullable', 'in:'.implode(',', PathMatcher::MODES)],
        ])->validate();
        $match = $data['match'] ?? 'exact';

        if ($data['type'] === 'path') {
            // The stars of a pattern pass through the normalisation unchanged.
            $data['value'] = app(NormalizePath::class)($data['value']);
            if (! PathMatcher::validPattern($match, $data['value'])) {
                throw ValidationException::withMessages(['value' => self::PATTERN_MESSAGE]);
            }
        } elseif ($match !== 'exact') {
            throw ValidationException::withMessages(['match' => self::MATCH_MESSAGE]);
        } elseif (! preg_match(self::EVENT_NAME, $data['value'])) {
            throw ValidationException::withMessages(['value' => self::EVENT_NAME_MESSAGE]);
        }

        return new self(trim($data['name']), $data['type'], $data['value'], (int) ($data['threshold'] ?? 1), $match);
    }
}
