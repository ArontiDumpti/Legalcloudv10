<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SyncUserRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->allows('users.manage') === true;
    }

    public function rules(): array
    {
        return [
            'roles' => ['required', 'array', 'min:1', 'max:1'],
            'roles.*' => ['required', 'string'],
            'organization_id' => ['prohibited'],
            'organizationId' => ['prohibited'],
        ];
    }
}
