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

use App\Analytics\Reporting\WhatChanged;
use PHPUnit\Framework\TestCase;

class WhatChangedTest extends TestCase
{
    private function rows(array $counts): array
    {
        return array_map(fn (string $value, int $count): array => ['value' => $value, 'label' => ucfirst($value), 'count' => $count], array_keys($counts), $counts);
    }

    public function test_the_value_that_gained_the_most_is_reported_with_its_change(): void
    {
        $change = (new WhatChanged)->describe($this->rows(['google' => 300, 'newsletter' => 180, 'direct' => 100]), $this->rows(['google' => 280, 'newsletter' => 60, 'direct' => 100]));

        $this->assertSame('newsletter', $change['value']);
        $this->assertSame('Newsletter', $change['label']);
        $this->assertSame('up', $change['direction']);
        $this->assertSame(120, $change['delta']);
        $this->assertSame(200, $change['percent']);
    }

    public function test_a_drop_is_reported_when_it_is_the_largest_move(): void
    {
        $change = (new WhatChanged)->describe($this->rows(['google' => 100, 'direct' => 200]), $this->rows(['google' => 400, 'direct' => 210]));

        $this->assertSame('google', $change['value']);
        $this->assertSame('down', $change['direction']);
        $this->assertSame(-300, $change['delta']);
        $this->assertSame(-75, $change['percent']);
    }

    public function test_a_value_that_was_absent_before_is_new_and_has_no_percentage(): void
    {
        $change = (new WhatChanged)->describe($this->rows(['claude' => 90, 'google' => 100]), $this->rows(['google' => 100]));

        $this->assertSame('claude', $change['value']);
        $this->assertNull($change['percent']);
        $this->assertTrue($change['is_new']);
    }

    public function test_nothing_is_reported_when_nothing_moved_enough(): void
    {
        $this->assertNull((new WhatChanged)->describe($this->rows(['google' => 102, 'direct' => 50]), $this->rows(['google' => 100, 'direct' => 49])));
    }

    public function test_nothing_is_reported_without_a_previous_period_or_without_traffic(): void
    {
        $this->assertNull((new WhatChanged)->describe($this->rows(['google' => 100]), []));
        $this->assertNull((new WhatChanged)->describe([], $this->rows(['google' => 100])));
    }
}
