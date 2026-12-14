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

namespace Tests\Unit;

use App\Support\BrandCss;
use PHPUnit\Framework\TestCase;

class BrandCssTest extends TestCase
{
    public function test_it_renders_the_same_bytes_as_the_client_for_every_fixture(): void
    {
        $fixture = json_decode((string) file_get_contents(__DIR__.'/../fixtures/accent-css.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertGreaterThanOrEqual(6, count($fixture));
        foreach ($fixture as $accent => $css) {
            $this->assertSame($css, BrandCss::accent($accent === 'none' ? null : $accent), (string) $accent);
        }
    }

    public function test_anything_but_a_six_digit_hex_colour_renders_nothing(): void
    {
        foreach (['red', '#fff', "#12ab34\n", '#12ab34}', '#12ab34;x', 12, null, []] as $value) {
            $this->assertSame('', BrandCss::accent($value));
        }
    }
}
