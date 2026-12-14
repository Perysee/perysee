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

use App\Analytics\InstanceHealth;
use App\Licensing\LicenseException;
use App\Licensing\Licensing;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\SignsLicenses;
use Tests\TestCase;

class LicensingTest extends TestCase
{
    use RefreshDatabase;
    use SignsLicenses;

    private const API = self::LICENSING_API;

    protected function setUp(): void
    {
        parent::setUp();
        $this->trustLicenseKey();
    }

    private function licensing(): Licensing
    {
        return $this->app->make(Licensing::class);
    }

    private function signed(array $overrides = [], string $keyId = 'lic-test'): array
    {
        return $this->signedLicense($overrides, $keyId);
    }

    private function activated(): void
    {
        Http::fake([self::API.'/api/v1/installation/activate' => Http::response(['token' => $this->fakeInstallationToken(), 'license' => $this->signed()])]);
        $this->licensing()->activate('pact_placeholder-key');
    }

    public function test_activation_sends_the_key_and_the_instance_then_keeps_a_verified_license(): void
    {
        $this->activated();

        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'/api/v1/installation/activate'
            && $request['activationKey'] === 'pact_placeholder-key'
            && $request['instanceId'] === $this->licensing()->instanceId()
            && $request['url'] === 'https://stats.example.org'
            && $request['coreVersion'] === config('perysee.version')
            && str_starts_with($request->header('User-Agent')[0], 'Perysee/'));
        $status = $this->licensing()->status();
        $this->assertSame('valid', $status['state']);
        $this->assertSame('pro', $status['plan']);
        $this->assertTrue($this->licensing()->grants('annotations'));
        $this->assertFalse($this->licensing()->grants('white-label'));
    }

    public function test_the_installation_token_is_encrypted_at_rest_and_never_shown(): void
    {
        $this->activated();

        $this->assertStringNotContainsString($this->fakeInstallationToken(), json_encode(app(InstanceHealth::class)->get(Licensing::STATE)));
        $this->assertStringNotContainsString($this->fakeInstallationToken(), json_encode($this->licensing()->status()));
    }

    public function test_the_instance_identifier_is_generated_once(): void
    {
        $id = $this->licensing()->instanceId();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id);
        $this->assertSame($id, $this->app->make(Licensing::class)->instanceId());
    }

    public function test_a_refused_activation_keeps_nothing_and_says_why(): void
    {
        Http::fake([self::API.'/*' => Http::response(['message' => 'This activation key is not valid.'], 403)]);

        try {
            $this->licensing()->activate('pact_wrong');
            $this->fail('The activation should have been refused.');
        } catch (LicenseException $exception) {
            $this->assertSame('This activation key is not valid.', $exception->getMessage());
        }
        $this->assertSame('none', $this->licensing()->status()['state']);
    }

    public function test_a_license_that_does_not_verify_is_refused(): void
    {
        $forged = $this->signed();
        $forged['document'] = str_replace('"pro"', '"agency"', $forged['document']);
        Http::fake([self::API.'/*' => Http::response(['token' => $this->fakeInstallationToken(), 'license' => $forged])]);

        $this->expectException(LicenseException::class);
        try {
            $this->licensing()->activate('pact_placeholder-key');
        } finally {
            $this->assertSame('none', $this->licensing()->status()['state']);
            // The key is spent: the instance frees its place in the account at once.
            Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'/api/v1/installation/deactivate'
                && $request->header('Authorization') === ['Bearer '.$this->fakeInstallationToken()]);
        }
    }

    public function test_a_license_for_another_instance_or_from_an_unknown_key_is_refused(): void
    {
        foreach ([$this->signed(['instanceId' => '00000000-0000-4000-8000-000000000000']), $this->signed([], 'lic-unknown')] as $license) {
            Http::fake([self::API.'/*' => Http::response(['token' => $this->fakeInstallationToken(), 'license' => $license])]);
            try {
                $this->licensing()->activate('pact_placeholder-key');
                $this->fail('The license should have been refused.');
            } catch (LicenseException) {
                $this->assertSame('none', $this->licensing()->status()['state']);
            }
        }
    }

    public function test_a_refresh_uses_the_token_and_replaces_the_license(): void
    {
        $this->activated();
        Http::fake([self::API.'/api/v1/installation/license*' => Http::response(['license' => $this->signed(['plan' => 'agency', 'entitlements' => ['white-label']])])]);

        $this->licensing()->refresh();

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), self::API.'/api/v1/installation/license?') && $request->header('Authorization') === ['Bearer '.$this->fakeInstallationToken()]);
        $this->assertSame('agency', $this->licensing()->status()['plan']);
        $this->assertTrue($this->licensing()->grants('white-label'));
    }

    public function test_the_instance_reports_only_how_many_sites_it_tracks(): void
    {
        Website::factory()->count(2)->create();
        Website::factory()->create(['is_demo' => true]);
        Website::factory()->create(['deleting_at' => now()]);

        $this->activated();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'/api/v1/installation/activate' && $request['sites'] === 2);

        Website::factory()->create();
        Http::fake([self::API.'/api/v1/installation/license*' => Http::response(['license' => $this->signed()])]);
        $this->licensing()->refresh();
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'/api/v1/installation/license?sites=3');
    }

    public function test_the_status_tells_when_the_account_tracks_more_sites_than_its_plan(): void
    {
        $until = now('UTC')->addDays(9)->startOfSecond();
        Http::fake([self::API.'/api/v1/installation/activate' => Http::response(['token' => $this->fakeInstallationToken(), 'license' => $this->signed(['sites' => 5, 'overLimit' => true, 'overLimitUntil' => $until->toIso8601String()])])]);
        $this->licensing()->activate('pact_placeholder-key');

        $status = $this->licensing()->status();
        $this->assertSame(5, $status['sites']);
        $this->assertTrue($status['over_limit']);
        $this->assertSame($until->toIso8601String(), $status['over_limit_until']);
        $this->assertSame('grace', $status['over_limit_state']);
    }

    public function test_the_status_says_when_this_instance_was_cut_for_going_over_the_plan(): void
    {
        Http::fake([self::API.'/api/v1/installation/activate' => Http::response(['token' => $this->fakeInstallationToken(), 'license' => $this->signed(['plan' => 'free', 'entitlements' => [], 'sites' => 5, 'overLimit' => true])])]);
        $this->licensing()->activate('pact_placeholder-key');

        $this->assertSame('cut', $this->licensing()->status()['over_limit_state']);
    }

    public function test_a_license_from_an_older_api_without_the_site_count_is_still_read(): void
    {
        $this->activated();

        $status = $this->licensing()->status();
        $this->assertSame('valid', $status['state']);
        $this->assertNull($status['sites']);
        $this->assertNull($status['over_limit_until']);
        $this->assertNull($status['over_limit_state']);
    }

    public function test_an_unreachable_api_keeps_the_license_for_the_offline_period_only(): void
    {
        $this->activated();
        Http::fake([self::API.'/*' => fn () => throw new ConnectionException('down')]);

        $this->travel(13)->days();
        $this->licensing()->refresh();
        $this->assertSame('valid', $this->licensing()->status()['state']);
        $this->assertNotNull($this->licensing()->status()['error']);
        $this->assertTrue($this->licensing()->grants('annotations'));

        $this->travel(2)->days();
        $this->assertSame('expired', $this->licensing()->status()['state']);
        $this->assertFalse($this->licensing()->grants('annotations'));
    }

    public function test_a_license_never_outlives_its_validity_even_when_checked_daily(): void
    {
        Http::fake([self::API.'/*' => Http::response(['token' => $this->fakeInstallationToken(), 'license' => $this->signed(['validUntil' => now('UTC')->addDays(2)->toIso8601String()])])]);
        $this->licensing()->activate('pact_placeholder-key');

        $this->travel(3)->days();
        $this->assertSame('expired', $this->licensing()->status()['state']);
        $this->assertFalse($this->licensing()->grants('annotations'));
    }

    public function test_a_revoked_installation_drops_its_license_at_the_next_check(): void
    {
        $this->activated();
        Http::fake([self::API.'/*' => Http::response(['message' => 'Unauthenticated access.'], 401)]);

        $this->licensing()->refresh();

        $this->assertSame('revoked', $this->licensing()->status()['state']);
        $this->assertFalse($this->licensing()->grants('annotations'));
    }

    public function test_deactivation_tells_the_api_and_forgets_the_license(): void
    {
        $this->activated();
        Http::fake([self::API.'/api/v1/installation/deactivate' => Http::response(null, 204)]);

        $this->licensing()->deactivate();

        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'/api/v1/installation/deactivate' && $request->method() === 'POST');
        $this->assertSame('none', $this->licensing()->status()['state']);
    }

    public function test_nothing_is_sent_before_an_activation(): void
    {
        Http::fake();

        $this->licensing()->refresh();

        Http::assertNothingSent();
        $this->assertSame('none', $this->licensing()->status()['state']);
    }

    public function test_the_licensing_address_must_use_https(): void
    {
        config(['perysee.licensing.api_url' => 'http://api.perysee.test']);
        Http::fake();

        $this->expectException(LicenseException::class);
        try {
            $this->licensing()->activate('pact_placeholder-key');
        } finally {
            Http::assertNothingSent();
        }
    }
}
