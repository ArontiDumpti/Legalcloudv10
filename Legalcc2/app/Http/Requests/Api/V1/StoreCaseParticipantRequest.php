<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCaseParticipantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->allows('cases.write') === true;
    }

    public function rules(): array
    {
        return [
            'usuarioId' => ['required', 'uuid', Rule::exists('users', 'public_id')->where('organization_id', $this->user()->organization_id)],
        ];
    }
}
