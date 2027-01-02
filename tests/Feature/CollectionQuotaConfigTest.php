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

use Illuminate\Support\Env;
use Tests\TestCase;

/** The number of events one address may send for one site is set by the host of the instance. */
class CollectionQuotaConfigTest extends TestCase
{
    /** @return array{max_attempts: int, decay_seconds: int} */
    private function limit(array $environment): array
    {
        $repository = Env::getRepository();
        foreach ($environment as $name => $value) {
            $repository->set($name, $value);
        }
        try {
            return (require config_path('perysee.php'))['collect']['rate_limit'];
        } finally {
            foreach (array_keys($environment) as $name) {
                $repository->clear($name);
            }
        }
    }

    public function test_the_default_is_120_a_minute(): void
    {
        $this->assertSame(['max_attempts' => 120, 'decay_seconds' => 60], $this->limit([]));
    }

    public function test_the_environment_changes_it(): void
    {
        $this->assertSame(['max_attempts' => 600, 'decay_seconds' => 30], $this->limit(['PERYSEE_COLLECT_RATE_LIMIT' => '600', 'PERYSEE_COLLECT_RATE_SECONDS' => '30']));
    }

    public function test_a_value_below_one_does_not_close_the_collector(): void
    {
        $this->assertSame(['max_attempts' => 1, 'decay_seconds' => 1], $this->limit(['PERYSEE_COLLECT_RATE_LIMIT' => '0', 'PERYSEE_COLLECT_RATE_SECONDS' => '0']));
    }
}
