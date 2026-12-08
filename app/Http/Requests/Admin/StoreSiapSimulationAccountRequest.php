<?php

namespace App\Http\Requests\Admin;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StoreSiapSimulationAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->canAccessAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! Str::endsWith(strtolower((string) $value), ['@gmail.com', '@googlemail.com'])) {
                        $fail('Email akun simulasi harus menggunakan domain @gmail.com agar kompatibel dengan form biodata SIAP.');
                    }
                },
            ],
            'phone' => ['required', 'string', 'max:30'],
            'birth_place' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'address' => ['required', 'string', 'max:1000'],
            'purpose' => ['nullable', 'string', 'max:500'],
            'redirect_target' => ['nullable', 'string', 'in:dashboard,siap'],
        ];
    }
}
