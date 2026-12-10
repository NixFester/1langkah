<?php

namespace App\Http\Requests\Siap;

use Illuminate\Foundation\Http\FormRequest;

class TransferSiapTokensRequest extends FormRequest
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
            'target_partner_id' => ['required', 'integer', 'exists:siap_partners,id'],
            'amount' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
