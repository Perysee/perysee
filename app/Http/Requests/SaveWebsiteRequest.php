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
use App\Support\Currencies;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveWebsiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $website = $this->route('website');

        return $website instanceof Website ? $this->user()->can('update', $website) : $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $domains = $this->input('allowed_domains', '');
        if ($domains === null) {
            $domains = [];
        }
        if (is_string($domains)) {
            $domains = array_values(array_filter(array_map(fn (string $domain) => strtolower(trim($domain)), preg_split('/\r\n|\r|\n/', $domains))));
        }
        $excluded = $this->input('excluded_paths');
        if (is_string($excluded)) {
            $this->merge(['excluded_paths' => array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $excluded))))]);
        }
        $referrers = $this->input('blocked_referrers');
        if (is_string($referrers)) {
            // A pasted address is kept as its host.
            $hosts = array_map(function (string $line): string {
                $line = strtolower(trim($line));

                return (string) (parse_url(str_contains($line, '://') ? $line : 'https://'.$line, PHP_URL_HOST) ?: $line);
            }, preg_split('/[\r\n,]+/', $referrers));
            $this->merge(['blocked_referrers' => array_values(array_unique(array_filter($hosts)))]);
        }
        if ($this->has('search_params')) {
            $names = is_string($this->input('search_params')) ? array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,]+/', $this->input('search_params')))))) : [];
            $this->merge(['search_params' => $names === [] ? null : implode(',', $names)]);
        }
        if (is_string($this->input('search_empty'))) {
            $this->merge(['search_empty' => trim($this->input('search_empty')) ?: null]);
        }
        if (is_string($this->input('currency'))) {
            $this->merge(['currency' => strtoupper(trim($this->input('currency'))) ?: null]);
        }
        $this->merge(['domain' => is_string($this->domain) ? strtolower(trim($this->domain)) : $this->domain, 'allowed_domains' => $domains]);
    }

    public function rules(): array
    {
        $domain = ['required', 'string', 'max:253', 'regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/'];

        return [
            'tracking_mode' => ['sometimes', 'required', 'in:pageviews,sessions'],
            'consent_required' => ['sometimes', 'required', 'boolean'],
            'track_outbound' => ['sometimes', 'required', 'boolean'],
            'track_downloads' => ['sometimes', 'required', 'boolean'],
            'track_404' => ['sometimes', 'required', 'boolean'],
            'track_forms' => ['sometimes', 'required', 'boolean'],
            'track_errors' => ['sometimes', 'required', 'boolean'],
            'track_vitals' => ['sometimes', 'required', 'boolean'],
            'track_reading' => ['sometimes', 'required', 'boolean'],
            'track_visitors' => ['sometimes', 'required', 'boolean'],
            // The address parameters that carry a search term, as a list of at most 8 names; the selector of the page without result.
            'search_params' => ['sometimes', 'nullable', 'string', 'max:160', function (string $attribute, mixed $value, Closure $fail): void {
                $names = explode(',', (string) $value);
                if (count($names) > 8 || array_filter($names, fn (string $name): bool => ! preg_match('/^[A-Za-z0-9_\-\[\]]{1,32}$/D', $name)) !== []) {
                    $fail('List up to 8 parameter names of letters, digits, - and _, separated by commas.');
                }
            }],
            'search_empty' => ['sometimes', 'nullable', 'string', 'max:120', 'regex:/^[^<>"\'`\x00-\x1f]+$/D'],
            'blocked_referrers' => ['sometimes', 'nullable', 'array', 'max:50'],
            'blocked_referrers.*' => ['required', 'string', 'max:253', 'regex:/^[a-z0-9.-]+\.[a-z0-9-]+$/D'],
            'excluded_paths' => ['sometimes', 'nullable', 'array', 'max:50'],
            'excluded_paths.*' => ['required', 'string', 'max:512', 'regex:/^\\/(?!\\/)[^?#]*$/D'],
            'name' => ['required', 'string', 'max:150'],
            'domain' => $domain,
            'allowed_domains' => ['present', 'array', 'max:20'],
            'allowed_domains.*' => $domain,
            'timezone' => ['required', 'string', 'timezone:all', 'max:64'],
            'currency' => ['sometimes', 'nullable', 'string', Rule::in(Currencies::CODES)],
        ];
    }

    public function siteAttributes(): array
    {
        $data = $this->validated();
        $data['allowed_domains'] = array_values(array_unique([$data['domain'], ...$data['allowed_domains']]));

        return $data;
    }
}
