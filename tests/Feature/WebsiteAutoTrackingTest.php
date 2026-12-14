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

use App\Analytics\Audit\AuditContext;
use App\Analytics\Audit\AuditProfile;
use App\Analytics\Audit\ConfigurationAudit;
use App\Analytics\Audit\Finding;
use App\Analytics\InstanceHealth;
use App\Installation\InstallationState;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The three automatic tracking options of a site: stored, off by default, logged, audited and passed to the snippet. */
class WebsiteAutoTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const OPTIONS = ['track_outbound', 'track_downloads', 'track_404'];

    private User $owner;

    private Website $site;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->owner = User::factory()->create();
        $this->site = Website::factory()->create(['domain' => 'example.com', 'allowed_domains' => ['example.com', 'shop.example.com']]);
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

    public function test_the_options_are_off_by_default_and_the_snippet_has_no_attribute(): void
    {
        $site = $this->site->fresh();
        foreach (self::OPTIONS as $option) {
            $this->assertFalse($site->{$option});
        }
        $this->assertStringNotContainsString('data-outbound', $this->snippet());
        $this->assertStringNotContainsString('data-downloads', $this->snippet());
        $this->assertStringNotContainsString('data-not-found', $this->snippet());
        $this->assertStringNotContainsString('data-allowed-domains', $this->snippet());
    }

    public function test_the_owner_turns_them_on_and_the_snippet_follows(): void
    {
        $this->put('/sites/'.$this->site->id, $this->payload(['track_outbound' => true, 'track_downloads' => '1', 'track_404' => 1]))->assertSessionHasNoErrors();

        $site = $this->site->fresh();
        foreach (self::OPTIONS as $option) {
            $this->assertTrue($site->{$option}, $option);
        }
        $snippet = $this->snippet();
        $this->assertStringContainsString(' data-outbound="true"', $snippet);
        $this->assertStringContainsString(' data-downloads="true"', $snippet);
        $this->assertStringContainsString(' data-not-found="auto"', $snippet);
        $this->assertStringContainsString(' data-allowed-domains="example.com,shop.example.com"', $snippet);

        $this->put('/sites/'.$this->site->id, $this->payload(['track_outbound' => false]))->assertSessionHasNoErrors();
        $this->assertFalse($this->site->fresh()->track_outbound);
        $this->assertTrue($this->site->fresh()->track_downloads, 'An absent option is kept.');
        $this->assertStringNotContainsString('data-outbound', $this->snippet());
        $this->assertStringNotContainsString('data-allowed-domains', $this->snippet(), 'The allowed domains only matter to outbound links.');
    }

    public function test_invalid_values_are_refused_and_a_viewer_cannot_change_them(): void
    {
        $this->put('/sites/'.$this->site->id, $this->payload(['track_outbound' => 'maybe']))->assertSessionHasErrors('track_outbound');

        $viewer = User::factory()->create();
        $this->site->members()->attach($viewer, ['role' => 'viewer']);
        $this->actingAs($viewer)->put('/sites/'.$this->site->id, $this->payload(['track_404' => true]))->assertForbidden();
        $this->assertFalse($this->site->fresh()->track_404);
    }

    public function test_a_new_site_can_start_with_them(): void
    {
        $this->post('/sites', ['name' => 'New', 'domain' => 'new.example', 'allowed_domains' => '', 'timezone' => 'UTC', 'track_downloads' => true])->assertSessionHasNoErrors();

        $site = Website::where('domain', 'new.example')->firstOrFail();
        $this->assertTrue($site->track_downloads);
        $this->assertFalse($site->track_outbound);
    }

    public function test_each_change_is_one_entry_of_the_continuity_log(): void
    {
        $this->put('/sites/'.$this->site->id, $this->payload(['track_outbound' => true, 'track_404' => true]))->assertSessionHasNoErrors();
        $this->put('/sites/'.$this->site->id, $this->payload(['track_outbound' => true]))->assertSessionHasNoErrors();

        $entries = DB::table('continuity_log')->where('website_id', $this->site->id)->orderBy('kind')->get();
        $this->assertSame(['auto_not_found', 'auto_outbound'], $entries->pluck('kind')->all());
        $this->assertSame(['events', 'events'], $entries->pluck('scope')->all());
        $this->assertSame(['breaks', 'breaks'], $entries->pluck('severity')->all());
    }

    public function test_the_configuration_audit_reports_the_options(): void
    {
        $finding = fn (): Finding => collect((new ConfigurationAudit)->run(new AuditContext(AuditProfile::generic(), app(InstanceHealth::class), Request::create('https://perysee.test/health/audit'))))->firstWhere('id', 'sites.auto_tracking');

        $this->assertSame(Finding::OK, $finding()->status);
        $this->assertSame('outbound links on no site, downloads on no site, not-found pages on no site', $finding()->value);
        $this->site->update(['track_downloads' => true]);
        $after = $finding();
        $this->assertSame(Finding::OK, $after->status);
        $this->assertStringContainsString('downloads on 1 site', $after->value);
        $this->assertStringContainsString($this->site->name, $after->explanation);
    }
}
