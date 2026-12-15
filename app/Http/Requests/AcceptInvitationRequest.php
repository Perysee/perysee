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

namespace App\Http\Requests;

use App\Models\SiteInvitation;
use App\Rules\BcryptPassword;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class AcceptInvitationRequest extends FormRequest
{
    /** An unusable token is answered before anything else, so that validation errors cannot tell it apart. */
    public function authorize(): bool
    {
        abort_unless(SiteInvitation::findPending((string) $this->route('token')), 404);

        return true;
    }

    /** A signed-in person only confirms; a new account needs a name and a password. */
    public function rules(): array
    {
        if ($this->user()) {
            return [];
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', Password::min(12), new BcryptPassword],
        ];
    }
}
