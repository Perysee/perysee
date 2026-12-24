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

use App\Analytics\Reporting\ReportSections;
use App\Installation\InstallationState;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** A WordPress asks to be connected to a site; the person agrees; the WordPress server trades a code for a token. */
class ConnectWordPressTest extends TestCase
{
    use RefreshDatabase;

    private const RETURN = 'https://shop.example/wp-admin/admin.php?page=perysee-connect';

    private User $owner;

    private Website $site;

    private string $verifier = 'a-verifier-of-enough-length-kept-by-the-wordpress-server-1234';

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->owner = User::factory()->create();
        $this->site = Website::factory()->create(['domain' => 'shop.example']);
        $this->site->members()->attach($this->owner, ['role' => 'owner']);
    }

    private function challenge(): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $this->verifier, true)), '+/', '-_'), '=');
    }

    /** @return array<string, string> */
    private function asked(array $over = []): array
    {
        return $over + ['return' => self::RETURN, 'state' => 'state123', 'challenge' => $this->challenge()];
    }

    private function approve(array $over = []): string
    {
        $response = $this->actingAs($this->owner)->post('/connect/wordpress', $this->asked() + $over + ['site' => $this->site->id]);
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query['code'] ?? '';
    }

    public function test_the_screen_names_the_wordpress_and_offers_the_sites_the_person_manages(): void
    {
        Website::factory()->create(['domain' => 'other.example']);
        $this->actingAs($this->owner)->get('/connect/wordpress?'.http_build_query($this->asked()))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('screen', 'connect.wordpress')->where('host', 'shop.example')->has('choices', 1)->where('selected', $this->site->id));
    }

    public function test_a_visitor_signs_in_first(): void
    {
        $this->get('/connect/wordpress?'.http_build_query($this->asked()))->assertRedirect('/login');
    }

    public function test_a_return_address_that_is_not_a_wp_admin_page_is_refused(): void
    {
        foreach (['https://shop.example/elsewhere', 'http://shop.example/wp-admin/admin.php', 'https://user@shop.example/wp-admin/admin.php', 'javascript:alert(1)'] as $return) {
            $this->actingAs($this->owner)->get('/connect/wordpress?'.http_build_query($this->asked(['return' => $return])))->assertStatus(422);
        }
    }

    public function test_approving_sends_a_code_back_that_gives_one_read_token_once(): void
    {
        $code = $this->approve();
        $this->assertNotSame('', $code);
        $this->assertSame(0, ApiToken::count(), 'No token exists before the exchange.');

        $answer = $this->postJson('/api/connect/exchange', ['code' => $code, 'verifier' => $this->verifier])->assertOk()->json();
        $this->assertSame($this->site->public_id, $answer['site_id']);
        $token = ApiToken::sole();
        $this->assertSame('WordPress – shop.example', $token->label);
        // Only what the plugin reads.
        $this->assertSame(ReportSections::WORDPRESS, $token->scopes);
        $this->actingAs($this->owner)->get('/sites/'.$this->site->id.'/api-tokens')->assertInertia(fn (Assert $page) => $page->where('presets.0.scopes', ReportSections::WORDPRESS));
        $this->withHeader('Authorization', 'Bearer '.$answer['token'])->getJson('/api/v1/site')->assertOk();

        $this->postJson('/api/connect/exchange', ['code' => $code, 'verifier' => $this->verifier])->assertStatus(404);
    }

    public function test_connecting_again_replaces_the_token_of_that_wordpress(): void
    {
        foreach ([1, 2] as $round) {
            $this->postJson('/api/connect/exchange', ['code' => $this->approve(), 'verifier' => $this->verifier])->assertOk();
        }
        $this->assertSame(1, ApiToken::whereNull('revoked_at')->count());
    }

    public function test_the_code_is_useless_without_the_verifier_and_expires(): void
    {
        $this->postJson('/api/connect/exchange', ['code' => $this->approve(), 'verifier' => str_repeat('x', 50)])->assertStatus(404);
        $code = $this->approve();
        $this->travel(11)->minutes();
        $this->postJson('/api/connect/exchange', ['code' => $code, 'verifier' => $this->verifier])->assertStatus(404);
        $this->assertSame(0, ApiToken::count());
    }

    public function test_only_who_manages_the_tokens_of_a_site_can_approve_it(): void
    {
        $viewer = User::factory()->create();
        $this->site->members()->attach($viewer, ['role' => 'viewer']);
        $this->actingAs($viewer)->post('/connect/wordpress', $this->asked() + ['site' => $this->site->id])->assertForbidden();
    }

    public function test_refusing_goes_back_without_a_code(): void
    {
        $response = $this->actingAs($this->owner)->post('/connect/wordpress', $this->asked() + ['site' => $this->site->id, 'refused' => true]);
        $this->assertSame(self::RETURN.'&error=denied&state=state123', $response->headers->get('Location'));
    }
}
