<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Conversation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AskAssistantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->allows('assistant.use') === true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('caseId')) {
            return;
        }

        $conversationId = $this->route('conversationId');
        if (! is_string($conversationId) || $conversationId === '') {
            return;
        }

        $caseId = Conversation::query()
            ->whereKey($conversationId)
            ->where('organization_id', $this->user()?->organization_id)
            ->where('user_id', $this->user()?->id)
            ->value('case_id');

        if (is_string($caseId) && $caseId !== '') {
            $this->merge(['caseId' => $caseId]);
        }
    }

    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:3', 'max:4000'],
            'caseId' => [
                'required',
                Rule::exists('legal_cases', 'id')->where('organization_id', $this->user()->organization_id),
            ],
            'documentIds' => ['nullable', 'array', 'max:50'],
            'documentIds.*' => [Rule::exists('documents', 'id')->where('organization_id', $this->user()->organization_id)],
            'answerMode' => ['nullable', Rule::in(['answer', 'summary'])],
        ];
    }

    public function messages(): array
    {
        return [
            'caseId.required' => 'Selecciona un expediente antes de consultar.',
            'question.required' => 'Escribe una pregunta.',
            'question.min' => 'La pregunta debe tener al menos 3 caracteres.',
            'question.max' => 'La pregunta es demasiado larga.',
        ];
    }
}
