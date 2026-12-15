<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->allows('users.manage') === true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:180'],
            'icon' => ['sometimes', 'required', 'string', Rule::in(Organization::ICONS)],
            'organization_id' => ['prohibited'],
            'organizationId' => ['prohibited'],
            'slug' => ['prohibited'],
            'status' => ['prohibited'],
            'plan' => ['prohibited'],
        ];
    }
}
