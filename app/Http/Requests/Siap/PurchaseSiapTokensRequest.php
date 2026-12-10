<?php

namespace App\Http\Requests\Siap;

use Illuminate\Foundation\Http\FormRequest;

class PurchaseSiapTokensRequest extends FormRequest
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
            'token_quantity' => ['required', 'integer', 'min:50', 'max:100000'],
            'payment_channel' => ['nullable', 'string', 'max:64'],
        ];
    }
}
