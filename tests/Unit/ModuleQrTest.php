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

namespace Tests\Unit;

use App\Modules\ModuleQr;
use PHPUnit\Framework\TestCase;

class ModuleQrTest extends TestCase
{
    public function test_a_text_becomes_an_svg_drawn_here_without_any_xml_prolog(): void
    {
        $svg = ModuleQr::svg('https://example.com/l/abc1234');

        $this->assertNotNull($svg);
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('</svg>', $svg);
        $this->assertStringNotContainsString('<?xml', $svg);
    }

    public function test_the_same_text_gives_the_same_drawing_and_another_text_another_one(): void
    {
        $this->assertSame(ModuleQr::svg('https://example.com/l/abc1234'), ModuleQr::svg('https://example.com/l/abc1234'));
        $this->assertNotSame(ModuleQr::svg('https://example.com/l/abc1234'), ModuleQr::svg('https://example.com/l/zzz9999'));
    }

    public function test_a_long_text_is_drawn_and_an_empty_one_is_not(): void
    {
        $this->assertNotNull(ModuleQr::svg('https://example.com/'.str_repeat('a', 500)));
        $this->assertNull(ModuleQr::svg(''));
    }

    public function test_a_text_too_long_for_a_code_gives_null_instead_of_an_error(): void
    {
        $this->assertNull(ModuleQr::svg(str_repeat('a', 5000)));
    }
}
