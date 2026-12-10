<?php

namespace App\Http\Requests\Siap;

use Illuminate\Foundation\Http\FormRequest;

class PurchaseSiapPackageRequest extends FormRequest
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
            'siap_package_id' => ['required', 'integer', 'exists:siap_packages,id'],
        ];
    }
}
