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
use App\Models\User;
use App\Models\Website;
use App\Support\Ui;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The follow-up of forms and of the internal search (tracker 1.4.0): off by default, stored, logged, passed to the snippet. */
class WebsiteFormsSearchTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->owner = User::factory()->create();
        $this->site = Website::factory()->create(['domain' => 'example.com', 'allowed_domains' => ['example.com']]);
        $this->site->members()->attach($this->owner, ['role' => 'owner']);
        $this->actingAs($this->owner);
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['name' => $this->site->name, 'domain' => $this->site->domain, 'allowed_domains' => implode("\n", $this->site->allowed_domains), 'timezone' => $this->site->timezone], $extra);
    }

    private function snippet(): string
    {
        $snippet = null;
        $this->get('/sites/'.$this->site->id.'/tracking')->assertOk()->assertInertia(function (Assert $page) use (&$snippet): void {
            $snippet = $page->toArray()['props']['snippet'];
        });

        return $snippet;
    }

    public function test_both_are_off_by_default_and_the_snippet_has_no_attribute(): void
    {
        $site = $this->site->fresh();
        $this->assertFalse($site->track_forms);
        $this->assertNull($site->search_params);
        $this->assertStringNotContainsString('data-forms', $this->snippet());
        $this->assertStringNotContainsString('data-search', $this->snippet());
    }

    public function test_the_owner_turns_them_on_and_the_snippet_follows(): void
    {
        $this->put('/sites/'.$this->site->id, $this->payload(['track_forms' => true, 'search_params' => ' q, s ,q', 'search_empty' => '.no-results']))->assertSessionHasNoErrors();

        $site = $this->site->fresh();
        $this->assertTrue($site->track_forms);
        $this->assertSame('q,s', $site->search_params, 'Names are trimmed and listed once.');
        $this->assertSame('.no-results', $site->search_empty);
        $snippet = $this->snippet();
        $this->assertStringContainsString(' data-forms="true"', $snippet);
        $this->assertStringContainsString(' data-search="q,s"', $snippet);
        $this->assertStringContainsString(' data-search-empty=".no-results"', $snippet);

        $this->put('/sites/'.$this->site->id, $this->payload(['search_params' => '']))->assertSessionHasNoErrors();
        $this->assertNull($this->site->fresh()->search_params);
        $this->assertTrue($this->site->fresh()->track_forms, 'An absent option is kept.');
        $this->assertStringNotContainsString('data-search', $this->snippet(), 'Without a parameter there is no search to follow, so the selector goes too.');
    }

    public function test_the_parameters_and_the_selector_are_checked(): void
    {
        $this->put('/sites/'.$this->site->id, $this->payload(['search_params' => 'q;s']))->assertSessionHasErrors('search_params');
        $this->put('/sites/'.$this->site->id, $this->payload(['search_params' => 'a,b,c,d,e,f,g,h,i']))->assertSessionHasErrors('search_params');
        $this->put('/sites/'.$this->site->id, $this->payload(['search_params' => str_repeat('a', 33)]))->assertSessionHasErrors('search_params');
        $this->put('/sites/'.$this->site->id, $this->payload(['search_params' => 'q', 'search_empty' => '<b onload="x">']))->assertSessionHasErrors('search_empty');
        $this->put('/sites/'.$this->site->id, $this->payload(['search_params' => 'q', 'search_empty' => str_repeat('a', 121)]))->assertSessionHasErrors('search_empty');
        $this->put('/sites/'.$this->site->id, $this->payload(['track_forms' => 'maybe']))->assertSessionHasErrors('track_forms');
        $this->assertNull($this->site->fresh()->search_params);
    }

    public function test_a_viewer_cannot_change_them(): void
    {
        $viewer = User::factory()->create();
        $this->site->members()->attach($viewer, ['role' => 'viewer']);

        $this->actingAs($viewer)->put('/sites/'.$this->site->id, $this->payload(['track_forms' => true]))->assertForbidden();
        $this->assertFalse($this->site->fresh()->track_forms);
    }

    public function test_a_new_site_can_start_with_them(): void
    {
        $this->post('/sites', ['name' => 'New', 'domain' => 'new.example', 'allowed_domains' => '', 'timezone' => 'UTC', 'track_forms' => true, 'search_params' => 'q'])->assertSessionHasNoErrors();

        $site = Website::where('domain', 'new.example')->firstOrFail();
        $this->assertTrue($site->track_forms);
        $this->assertSame('q', $site->search_params);
    }

    public function test_each_change_is_one_entry_of_the_continuity_log(): void
    {
        $this->put('/sites/'.$this->site->id, $this->payload(['track_forms' => true, 'search_params' => 'q']))->assertSessionHasNoErrors();
        $this->put('/sites/'.$this->site->id, $this->payload(['track_forms' => true, 'search_params' => 'q,s']))->assertSessionHasNoErrors();

        $entries = DB::table('continuity_log')->where('website_id', $this->site->id)->orderBy('id')->get();
        $this->assertSame(['auto_forms', 'auto_search', 'auto_search'], $entries->pluck('kind')->all());
        $this->assertSame(['events', 'events', 'events'], $entries->pluck('scope')->all());
        $this->assertSame(['breaks', 'breaks', 'breaks'], $entries->pluck('severity')->all());
    }

    public function test_the_integration_endpoint_hands_the_attributes_to_the_plugins(): void
    {
        $this->site->update(['track_forms' => true, 'search_params' => 'q,s', 'search_empty' => '.none']);

        $attributes = Ui::snippetAttributes($this->site->fresh());

        $this->assertSame('true', $attributes['data-forms']);
        $this->assertSame('q,s', $attributes['data-search']);
        $this->assertSame('.none', $attributes['data-search-empty']);
    }
}
