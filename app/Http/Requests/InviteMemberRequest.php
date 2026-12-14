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

use App\Models\Website;
use App\Support\SiteRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $website = $this->route('website');

        return $website instanceof Website && $this->user()->can('manageMembers', $website);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => mb_strtolower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        $website = $this->route('website');

        return [
            'email' => ['required', 'string', 'email', 'max:255', Rule::notIn($website->members()->pluck('users.email')->map(fn (string $email) => mb_strtolower($email))->all())],
            'role' => ['required', Rule::enum(SiteRole::class)],
        ];
    }

    public function messages(): array
    {
        return ['email.not_in' => 'This person already has access to the site.'];
    }
}
