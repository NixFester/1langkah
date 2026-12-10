<?php

namespace App\Http\Requests\Siap;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GrantSiapMouRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAccessAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'siap_partner_id' => ['required', 'integer', 'exists:siap_partners,id'],
            'grant_type' => ['required', Rule::in(['tokens', 'package'])],
            'token_amount' => ['nullable', 'integer', 'min:1'],
            'siap_package_id' => ['nullable', 'integer', 'exists:siap_packages,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
