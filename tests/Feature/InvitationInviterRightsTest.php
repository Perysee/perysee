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
use App\Models\SiteInvitation;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** An invitation stays valid only while its issuer may still manage the members of the site. */
class InvitationInviterRightsTest extends TestCase
{
    use RefreshDatabase;

    private Website $site;

    private User $owner;

    private User $inviter;

    protected function setUp(): void
    {
        parent::setUp();
        app(InstallationState::class)->exclusive(fn () => app(InstallationState::class)->complete());
        $this->site = Website::factory()->create();
        [$this->owner, $this->inviter] = User::factory()->count(2)->create()->all();
        $this->site->members()->attach([$this->owner->id => ['role' => 'owner'], $this->inviter->id => ['role' => 'owner']]);
    }

    /** @return array{0: SiteInvitation, 1: string} */
    private function invite(?User $by = null): array
    {
        return SiteInvitation::issue($this->site, 'new@example.com', 'owner', $by ?? $this->inviter);
    }

    private function assertRefused(string $token): void
    {
        $this->post('/logout');
        $this->get('/invitations/'.$token)->assertNotFound();
        $this->post('/invitations/'.$token, ['name' => 'New Person', 'password' => 'a-long-enough-password'])->assertNotFound();
        $this->assertFalse(User::where('email', 'new@example.com')->exists());
    }

    public function test_demoting_the_inviter_revokes_their_invitations_for_good(): void
    {
        [$invitation, $token] = $this->invite();
        [$kept] = SiteInvitation::issue($this->site, 'other@example.com', 'viewer', $this->owner);

        $this->actingAs($this->owner)->put("/sites/{$this->site->id}/team/{$this->inviter->id}", ['role' => 'analyst'])->assertRedirect();

        $this->assertNotNull($invitation->fresh()->revoked_at);
        $this->assertNull($kept->fresh()->revoked_at);
        $this->actingAs($this->owner)->put("/sites/{$this->site->id}/team/{$this->inviter->id}", ['role' => 'owner'])->assertRedirect();
        $this->assertRefused($token);
    }

    public function test_removing_the_inviter_revokes_their_invitations(): void
    {
        [$invitation, $token] = $this->invite();

        $this->actingAs($this->owner)->delete("/sites/{$this->site->id}/team/{$this->inviter->id}")->assertRedirect();

        $this->assertNotNull($invitation->fresh()->revoked_at);
        $this->assertRefused($token);
    }

    public function test_leaving_the_site_revokes_the_invitations_sent(): void
    {
        [$invitation, $token] = $this->invite();

        $this->actingAs($this->inviter)->delete("/sites/{$this->site->id}/team/me")->assertRedirect();

        $this->assertNotNull($invitation->fresh()->revoked_at);
        $this->assertRefused($token);
    }

    public function test_acceptance_checks_the_current_right_of_the_inviter(): void
    {
        [$invitation, $token] = $this->invite();
        // A membership changed outside the team screens; an instance administrator has no implicit right either.
        $this->inviter->forceFill(['is_admin' => true])->save();
        $this->site->members()->updateExistingPivot($this->inviter->id, ['role' => 'viewer']);

        $this->assertRefused($token);
        $this->assertNull($invitation->fresh()->accepted_at);
    }

    public function test_an_invitation_whose_issuer_account_is_gone_is_refused(): void
    {
        [, $token] = $this->invite();
        $this->inviter->delete();

        $this->assertRefused($token);
    }

    public function test_a_renewed_or_resent_invitation_belongs_to_the_latest_issuer(): void
    {
        [$invitation] = $this->invite();
        [, $token] = $this->invite($this->owner);
        $this->assertSame($this->owner->id, $invitation->fresh()->invited_by);

        [$resent] = SiteInvitation::issue($this->site, 'resent@example.com', 'viewer', $this->inviter);
        $this->actingAs($this->owner)->post("/sites/{$this->site->id}/invitations/{$resent->id}/resend")->assertRedirect();
        $this->assertSame($this->owner->id, $resent->fresh()->invited_by);

        $this->actingAs($this->owner)->delete("/sites/{$this->site->id}/team/{$this->inviter->id}")->assertRedirect();
        $this->assertNull($resent->fresh()->revoked_at);
        $this->post('/logout');
        $this->post('/invitations/'.$token, ['name' => 'New Person', 'password' => 'a-long-enough-password'])->assertRedirect('/sites/'.$this->site->id);
    }
}
