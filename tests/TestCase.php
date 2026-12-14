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

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    protected string $installationDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installationDirectory = sys_get_temp_dir().'/perysee-test-'.bin2hex(random_bytes(8));
        mkdir($this->installationDirectory, 0700);
        config([
            'perysee.installation_path' => $this->installationDirectory.'/private',
            'perysee.environment_path' => $this->installationDirectory.'/.env',
            'app.locale' => 'en',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->installationDirectory);
        parent::tearDown();
    }
}
