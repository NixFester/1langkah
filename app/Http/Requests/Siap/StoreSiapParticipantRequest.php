<?php

namespace App\Http\Requests\Siap;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSiapParticipantRequest extends FormRequest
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
            'full_name' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'blood_type' => ['nullable', Rule::in(['A', 'B', 'AB', 'O'])],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
            'siap_assessment_id' => ['required', 'integer', 'exists:siap_assessments,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
