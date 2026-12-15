<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->allows('categories.manage') === true;
    }

    public function rules(): array
    {
        $categoryId = $this->route('categoryId');

        return [
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:120', Rule::unique('categories', 'name')->where('organization_id', $this->user()->organization_id)->ignore($categoryId)],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'color' => ['sometimes', 'nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }
}
