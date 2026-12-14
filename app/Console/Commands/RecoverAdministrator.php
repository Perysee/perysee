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

namespace App\Console\Commands;

use App\Installation\InstallationState;
use App\Models\User;
use App\Models\UserSession;
use App\Rules\BcryptPassword;
use App\Support\AccessLog;
use App\Support\TwoFactor;
use App\Support\UserSessions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class RecoverAdministrator extends Command
{
    protected $signature = 'perysee:recover-admin {email : Existing administrator email} {--reset-2fa : Also remove the administrator\'s two-factor authentication (lost phone and recovery codes)}';

    protected $description = 'Reset an existing administrator password using a hidden prompt and restore the installation lock';

    public function handle(): int
    {
        $user = User::where('email', strtolower($this->argument('email')))->where('is_admin', true)->first();
        if (! $user) {
            $this->error('Administrator not found. This command does not create accounts or grant permissions.');

            return self::FAILURE;
        }
        $password = $this->secret('New password (at least 12 characters)');
        $confirmation = $this->secret('Confirm new password');
        $validator = Validator::make(['password' => $password, 'password_confirmation' => $confirmation], ['password' => ['required', 'confirmed', Password::min(12), new BcryptPassword]]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }
        app(InstallationState::class)->exclusive(function () use ($user, $password): void {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            app(InstallationState::class)->complete();
        });
        if ($this->option('reset-2fa')) {
            // Shell access already means control of the instance, so this is allowed, but it is never silent.
            app(TwoFactor::class)->disable($user);
            AccessLog::record(AccessLog::TWOFACTOR_DISABLED, $user, null, ['actor' => 'cli']);
            $this->info('Two-factor authentication removed. Set it up again after signing in.');
        }
        // The password already ends the old sessions; the list must not keep showing them.
        try {
            app(UserSessions::class)->revokeOthers($user);
        } catch (\Throwable $exception) {
            UserSession::where('user_id', $user->getKey())->delete();
        }
        $this->info('Administrator password updated. Installation is locked. Existing sessions must sign in again.');

        return self::SUCCESS;
    }
}
