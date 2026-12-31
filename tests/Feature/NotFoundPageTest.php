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

use App\Installation\InstallationState;
use App\Models\Website;
use App\Modules\ModuleExtensions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotFoundPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
    }

    public function test_an_unknown_address_leads_back_to_the_sites(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('Nothing on this page')->assertSee('Back to my sites')->assertSee('pery/surprised.webp', false);
    }

    public function test_the_page_stays_neutral_as_soon_as_a_module_can_rebrand_the_instance(): void
    {
        app(ModuleExtensions::class)->brand('demo', fn (?Website $site = null): array => ['name' => 'Agency']);

        $this->get('/no-such-page')->assertNotFound()->assertDontSee('<img', false)->assertDontSee('Perysee');
    }
}
