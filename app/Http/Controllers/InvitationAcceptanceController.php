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

namespace App\Http\Controllers;

use App\Http\Requests\AcceptInvitationRequest;
use App\Models\SiteInvitation;
use App\Models\User;
use App\Models\Website;
use App\Modules\Events\DomainEvents;
use App\Modules\Events\InvitationAccepted;
use App\Support\AccessLog;
use App\Support\SiteRole;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opening the link only shows the invitation; the token is consumed by the POST. Every token that is not pending
 * (unknown, expired, revoked, used) gets the same 404.
 */
class InvitationAcceptanceController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $invitation = SiteInvitation::findPending($token);
        if (! $invitation || $invitation->website->deleting_at || ! $invitation->isBackedByInviter($invitation->website)) {
            // Whoever follows an old invitation reads why, as for a shared report; every cause gives the same page.
            return response()->view('share-unavailable', [], 404);
        }

        return Ui::render('invitation', ['invitation' => [
            'site' => $invitation->website->name,
            'domain' => $invitation->website->domain,
            'role' => $invitation->role,
            'roleLabel' => SiteRole::of($invitation->role)?->label() ?? $invitation->role,
            'email' => $invitation->email,
            'accept_url' => route('invitations.accept', $token, false),
        ]])->toResponse($request);
    }

    public function accept(AcceptInvitationRequest $request, string $token): RedirectResponse
    {
        $joined = null;
        // Read outside the transaction: its first read must be the locking one, or the rights below could be stale.
        $websiteId = SiteInvitation::findPending($token)?->website_id;
        abort_if($websiteId === null, 404);
        $outcome = DB::transaction(function () use ($request, $token, $websiteId, &$joined): Website|RedirectResponse {
            // The site first, then the invitation: the order of SiteTeam and of SiteInvitation::issue.
            $website = Website::whereKey($websiteId)->lockForUpdate()->first();
            abort_if(! $website || $website->deleting_at, 404);
            $invitation = SiteInvitation::pending()->where('token_hash', SiteInvitation::hashToken($token))->lockForUpdate()->first();
            abort_if(! $invitation || ! $invitation->isBackedByInviter($website), 404);

            // After five failures the invitation is closed to everyone, the invited person included: it has to be sent again.
            $failures = 'invitation-fail:'.$invitation->id;
            abort_if(RateLimiter::tooManyAttempts($failures, 5), 404);
            $user = $request->user();
            $created = false;
            if ($user) {
                // Never say which address was invited.
                if (mb_strtolower($user->email) !== $invitation->email) {
                    RateLimiter::hit($failures, 3600);
                    throw ValidationException::withMessages(['invitation' => __('This invitation is not valid for this account.')]);
                }
            } elseif (User::whereRaw('lower(email) = ?', [$invitation->email])->exists()) {
                // The holder of the link asks to sign in first; the page then returns here.
                $request->session()->put('url.intended', route('invitations.show', $token));

                return redirect()->route('login');
            } else {
                $user = User::create(['name' => $request->validated('name'), 'email' => $invitation->email, 'password' => $request->validated('password')]);
                $created = true;
                // The address counts as verified only when a message really reached it.
                if ($invitation->last_sent_at) {
                    $user->forceFill(['email_verified_at' => now()])->save();
                }
            }
            $current = $website->members()->whereKey($user->id)->first();
            if (! $current) {
                $website->members()->attach($user, ['role' => $invitation->role]);
                $website->forgetRoles();
            } elseif (SiteRole::from($invitation->role)->outranks(SiteRole::of($current->pivot->role) ?? SiteRole::Client)) {
                // An invitation only raises a role, never lowers it.
                $website->members()->updateExistingPivot($user->id, ['role' => $invitation->role]);
                $website->forgetRoles();
            }
            $invitation->forceFill(['accepted_at' => now('UTC')])->save();
            $joined = [$website->id, $invitation->role, $created, $user->id];
            if (! $request->user()) {
                Auth::login($user);
            }

            return $website;
        });
        if ($outcome instanceof RedirectResponse) {
            return $outcome;
        }
        $request->session()->regenerate();
        // Module events (ADR 005): after the commit, delivered once the response is sent; ids only, no name or address.
        $events = app(DomainEvents::class);
        if ($joined !== null && $events->listening(InvitationAccepted::class)) {
            $events->publishAfterResponse(new InvitationAccepted(...$joined));
        }
        AccessLog::record(AccessLog::INVITATION_ACCEPTED, $request->user(), $request, ['site_id' => $outcome->id]);

        return redirect()->route('sites.show', $outcome);
    }
}
