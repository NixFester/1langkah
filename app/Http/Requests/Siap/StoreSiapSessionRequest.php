<?php

namespace App\Http\Requests\Siap;

use Illuminate\Foundation\Http\FormRequest;

class StoreSiapSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'siap_assessment_id' => ['required', 'integer', 'exists:siap_assessments,id'],
            'title' => ['required', 'string', 'max:255'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'time_limit_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:10'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'activate_now' => ['nullable', 'boolean'],
            'participant_ids' => ['required', 'array', 'min:1'],
            'participant_ids.*' => ['integer', 'exists:siap_participants,id'],
        ];
    }
}
