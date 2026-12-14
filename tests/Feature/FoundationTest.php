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

use Tests\TestCase;

class FoundationTest extends TestCase
{
    public function test_an_uninstalled_instance_redirects_to_the_installer(): void
    {
        $this->get('/')->assertRedirect('/install');
    }

    public function test_health_is_available_without_a_database_connection(): void
    {
        config(['database.default' => 'mariadb', 'database.connections.mariadb.host' => 'unavailable.invalid']);

        $this->get('/up')->assertOk();
    }

    public function test_an_uninstalled_collector_does_not_acknowledge_events(): void
    {
        $this->postJson('/api/collect', ['v' => 1, 'site' => 'example', 'type' => 'pageview', 'path' => '/'])
            ->assertStatus(503);
    }
}
