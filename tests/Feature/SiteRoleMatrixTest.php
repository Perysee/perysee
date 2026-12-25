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
use App\Support\SiteRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Every route of the Core that names a site, for every role: a role without the capability gets a 403, a role with it
 * never does (ADR 017). A route that names a site and is missing from ROUTES fails the test: every new route has to be
 * classified here, since a single hole exposes the data of a site.
 */
class SiteRoleMatrixTest extends TestCase
{
    use RefreshDatabase;

    /** Route name => the capability it needs. */
    private const ROUTES = [
        'sites.filter-options' => 'view',
        'sites.api.recent' => 'view',
        'sites.api' => 'view',
        'sites.funnels.index' => 'view',
        'sites.funnels.store' => 'manageMeasurement',
        'sites.funnels.calculate' => 'view',
        'sites.journeys.calculate' => 'view',
        'sites.funnels.show' => 'view',
        'sites.funnels.update' => 'manageMeasurement',
        'sites.funnels.archive' => 'manageMeasurement',
        'sites.journeys' => 'view',
        'sites.journeys.status' => 'view',
        'sites.journeys.export' => 'view',
        'sites.goals.index' => 'view',
        'sites.goals.store' => 'manageMeasurement',
        'sites.goals.preview' => 'view',
        'sites.goals.show' => 'view',
        'sites.goals.update' => 'manageMeasurement',
        'sites.goals.target' => 'manageMeasurement',
        'sites.goals.archive' => 'manageMeasurement',
        'sites.goals.export' => 'view',
        'sites.goals.api' => 'view',
        'sites.performance' => 'view',
        'sites.reading' => 'view',
        'sites.crawlers' => 'view',
        'sites.crawlers.export' => 'view',
        'sites.reading.export' => 'view',
        'sites.performance.export' => 'view',
        'sites.errors.resolve' => 'manageMeasurement',
        'sites.errors' => 'view',
        'sites.errors.export' => 'view',
        'sites.broken-links' => 'view',
        'sites.broken-links.export' => 'view',
        'sites.events.properties.index' => 'view',
        'sites.events.properties.export' => 'view',
        'sites.events.properties.api' => 'view',
        'sites.export' => 'view',
        'sites.favicon' => 'view',
        'sites.sharing' => 'share',
        'sites.sharing.store' => 'share',
        'sites.sharing.update' => 'share',
        'sites.sharing.destroy' => 'share',
        'sites.api-tokens' => 'manageApiTokens',
        'sites.api-tokens.store' => 'manageApiTokens',
        'sites.api-tokens.destroy' => 'manageApiTokens',
        'sites.tracking' => 'seeSetup',
        'sites.verify' => 'seeSetup',
        'sites.emails' => 'view',
        'sites.email-links' => 'view',
        'sites.pixels' => 'seeSetup',
        'sites.pixels.store' => 'manageMeasurement',
        'sites.pixels.revoke' => 'manageMeasurement',
        'sites.pixels.consent' => 'manageMeasurement',
        'sites.verify.probe' => 'update',
        'sites.onboarding' => 'update',
        'sites.onboarding.status' => 'update',
        'sites.team' => 'seeSetup',
        'sites.team.leave' => 'view',
        'sites.team.update' => 'manageMembers',
        'sites.team.destroy' => 'manageMembers',
        'sites.invitations.store' => 'manageMembers',
        'sites.invitations.resend' => 'manageMembers',
        'sites.invitations.revoke' => 'manageMembers',
        'sites.section' => 'view',
        'demo.show' => 'view',
        'sites.edit' => 'update',
        'sites.update' => 'update',
        'sites.destroy' => 'delete',
        'sites.show' => 'view',
        'sites.overview' => 'view',
    ];

    /**
     * Routes the client portal refuses on top of the policy (RestrictPortalUsers): a person who is only a client
     * previews no goal definition and opens no demonstration page.
     */
    private const PORTAL_REFUSED = ['sites.goals.preview', 'demo.show'];

    /** Values for the other parameters of a route; a missing record answers 404, which is not a 403. */
    private const PARAMETERS = ['funnel' => 999, 'goal' => 999, 'report' => 999, 'link' => 'missing', 'token' => 999, 'member' => 999, 'invitation' => 999, 'pixel' => 999, 'section' => 'pages'];

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /** @return list<Route> */
    private function siteRoutes(): array
    {
        return array_values(array_filter(Router::getRoutes()->getRoutes(), function (Route $route): bool {
            // Module routes are covered by each module's own tests.
            return in_array('website', $route->parameterNames(), true) && ! str_starts_with($route->uri(), 'modules/') && ! str_starts_with($route->uri(), 'api/v1/');
        }));
    }

    public function test_every_route_that_names_a_site_is_classified(): void
    {
        $missing = array_filter(array_map(fn (Route $route): ?string => isset(self::ROUTES[$route->getName()]) ? null : ($route->getName() ?? $route->uri()), $this->siteRoutes()));
        $this->assertSame([], array_values($missing), 'Classify these routes in SiteRoleMatrixTest::ROUTES.');
    }

    public function test_each_role_reaches_exactly_the_routes_of_its_capabilities(): void
    {
        $failures = [];
        foreach ($this->siteRoutes() as $route) {
            $capability = self::ROUTES[$route->getName()] ?? null;
            if ($capability === null) {
                continue;
            }
            foreach ([...SiteRole::cases(), null] as $role) {
                $site = Website::factory()->create(['domain' => 'matrix.example']);
                $user = User::factory()->create();
                if ($role !== null) {
                    $site->members()->attach($user, ['role' => $role->value]);
                    // A second owner, so the last-owner rule never hides a 403.
                    $site->members()->attach(User::factory()->create(), ['role' => 'owner']);
                }
                $parameters = ['website' => $site->id];
                foreach (array_diff($route->parameterNames(), ['website']) as $name) {
                    $parameters[$name] = $route->getName() === 'sites.api' && $name === 'report' ? 'overview' : self::PARAMETERS[$name];
                }
                $method = collect($route->methods())->first(fn (string $method): bool => $method !== 'HEAD');
                $status = $this->actingAs($user)->call($method, route($route->getName(), $parameters, false), ['confirmation' => 'matrix.example'])->getStatusCode();
                $allowed = ($role?->can($capability) ?? false) && ! ($role === SiteRole::Client && in_array($route->getName(), self::PORTAL_REFUSED, true));
                $label = ($role?->value ?? 'stranger').' '.$method.' '.$route->getName();
                if ($allowed && in_array($status, [403, 500], true)) {
                    $failures[] = "{$label}: expected access, got {$status}";
                } elseif (! $allowed && $status !== 403 && ! ($route->getName() === 'demo.show' && $status === 404)) {
                    // The demo page exists in the local environment only: elsewhere it is a 404 for everyone.
                    $failures[] = "{$label}: expected 403, got {$status}";
                }
            }
        }
        $this->assertSame([], $failures);
    }
}
