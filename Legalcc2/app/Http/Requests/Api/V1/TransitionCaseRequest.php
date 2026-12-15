<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->allows('cases.write') === true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['draft', 'open', 'in_review', 'closed', 'archived'])],
        ];
    }
}
