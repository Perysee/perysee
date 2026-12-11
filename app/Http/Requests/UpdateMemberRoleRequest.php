<?php

namespace App\Http\Requests;

use App\Models\Website;
use App\Support\SiteRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemberRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $website = $this->route('website');

        return $website instanceof Website && $this->user()->can('manageMembers', $website);
    }

    public function rules(): array
    {
        return ['role' => ['required', Rule::enum(SiteRole::class)]];
    }
}
