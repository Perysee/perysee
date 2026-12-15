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

namespace Tests\Feature;

use App\Analytics\Privacy\NormalizePath;
use Tests\TestCase;

class PathNormalizationTest extends TestCase
{
    public function test_paths_are_private_and_canonical_on_both_sides_of_collection(): void
    {
        $normalize = app(NormalizePath::class);
        foreach (json_decode(file_get_contents(base_path('tests/Fixtures/paths.json')), true) as $fixture) {
            $this->assertSame($fixture['expected'], $normalize($fixture['input']));
            $this->assertSame($fixture['expected'], $normalize($normalize($fixture['input'])));
        }
    }
}
